<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Room;
use App\Models\User;
use App\Services\AccountLifecycle;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Assigns the rooms and categories each Pengelola manages. Pengelola keep their
 * authority to grant category access to Penyewa; this never touches those grants.
 */
class ScopeController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();

        return view('admin.scopes.index', [
            'search' => $search,
            'managers' => User::query()
                ->where('role', 'Pengelola')
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $term = '%'.addcslashes($search, '%_\\').'%';
                    $query->where(fn (Builder $query) => $query->whereLike('name', $term)
                        ->orWhereLike('email', $term)
                        ->orWhereHas('managedRooms', fn (Builder $rooms) => $rooms->whereLike('rooms.name', $term))
                        ->orWhereHas('managedCategories', fn (Builder $categories) => $categories->whereLike('categories.name', $term)));
                })
                ->with(['managedRooms:id,name', 'managedCategories:id,name'])
                ->orderBy('name')
                ->paginate(15)
                ->withQueryString(),
            'orphanedRooms' => Room::query()
                ->where('status', '!=', 'inactive')
                ->whereDoesntHave('managers', fn (Builder $query) => $query->where('users.is_active', true))
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
        ]);
    }

    public function edit(User $manager): View
    {
        $this->ensureManager($manager);

        return view('admin.scopes.edit', [
            'manager' => $manager,
            'rooms' => Room::query()->with('category:id,name')->orderBy('name')->get(),
            'categories' => Category::query()->orderBy('name')->get(),
            'selectedRooms' => old('rooms', $manager->managedRooms()->pluck('rooms.id')->all()),
            'selectedCategories' => old('categories', $manager->managedCategories()->pluck('categories.id')->all()),
        ]);
    }

    public function review(Request $request, User $manager, AccountLifecycle $lifecycle): View
    {
        $this->ensureManager($manager);
        $changes = $this->changes($request, $manager);

        return view('admin.scopes.review', [
            'manager' => $manager,
            ...$changes,
            'orphanedRooms' => $lifecycle->orphanedRooms($manager, $changes['removedRooms']->pluck('id')->all()),
        ]);
    }

    public function update(Request $request, User $manager, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManager($manager);
        $changes = $this->changes($request, $manager);

        if ($changes['addedRooms']->isEmpty() && $changes['removedRooms']->isEmpty()
            && $changes['addedCategories']->isEmpty() && $changes['removedCategories']->isEmpty()) {
            return redirect()->route('admin.scopes.index')->with('sukses', 'Tidak ada perubahan cakupan.');
        }

        DB::transaction(function () use ($manager, $changes): void {
            $manager->managedRooms()->sync($changes['roomIds']);
            $manager->managedCategories()->sync($changes['categoryIds']);
        });

        $summary = collect([
            'Ruangan ditambah' => $changes['addedRooms'],
            'Ruangan dihapus' => $changes['removedRooms'],
            'Kategori ditambah' => $changes['addedCategories'],
            'Kategori dihapus' => $changes['removedCategories'],
        ])->filter(fn ($items): bool => $items->isNotEmpty())
            ->map(fn ($items, string $label): string => $label.': '.$items->pluck('name')->join(', '))
            ->join('. ');

        $logger->record($request->user(), 'scope.updated', $manager->name, $manager, description: $summary.'.');

        return redirect()->route('admin.scopes.index')->with('sukses', 'Cakupan '.$manager->name.' diperbarui.');
    }

    private function ensureManager(User $manager): void
    {
        abort_unless($manager->role === 'Pengelola', 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function changes(Request $request, User $manager): array
    {
        $validated = $request->validate([
            'rooms' => ['array'],
            'rooms.*' => ['integer', 'distinct', 'exists:rooms,id'],
            'categories' => ['array'],
            'categories.*' => ['integer', 'distinct', 'exists:categories,id'],
        ]);

        $roomIds = array_map('intval', $validated['rooms'] ?? []);
        $categoryIds = array_map('intval', $validated['categories'] ?? []);
        $currentRooms = $manager->managedRooms()->pluck('rooms.id')->all();
        $currentCategories = $manager->managedCategories()->pluck('categories.id')->all();
        $rooms = fn (array $ids) => Room::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
        $categories = fn (array $ids) => Category::query()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);

        return [
            'roomIds' => $roomIds,
            'categoryIds' => $categoryIds,
            'addedRooms' => $rooms(array_diff($roomIds, $currentRooms)),
            'removedRooms' => $rooms(array_diff($currentRooms, $roomIds)),
            'addedCategories' => $categories(array_diff($categoryIds, $currentCategories)),
            'removedCategories' => $categories(array_diff($currentCategories, $categoryIds)),
        ];
    }
}
