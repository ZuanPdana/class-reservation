<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use App\Notifications\CategoryAccessChanged;
use App\Services\AccessService;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Manages category grants for Penyewa strictly within the authenticated manager's scope.
 * Grants belonging to categories outside this manager's scope are never touched.
 */
class GrantController extends Controller
{
    public function index(Request $request): View
    {
        $manager = $request->user();
        $managedCategoryIds = $manager->managedCategories()->pluck('categories.id')->all();
        $search = $request->string('q')->trim()->toString();
        $categoryId = $request->integer('kategori') ?: null;

        $tenants = User::query()
            ->where('role', 'Penyewa')
            ->where('is_active', true)
            ->when($search !== '', function (Builder $q) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->whereLike('name', $term)->orWhereLike('email', $term));
            })
            ->when($categoryId && in_array($categoryId, $managedCategoryIds, true), function (Builder $q) use ($categoryId): void {
                $q->whereHas('categories', fn (Builder $c) => $c->where('categories.id', $categoryId)->whereNull('category_user.revoked_at'));
            })
            ->with(['categories' => fn ($q) => $q->whereIn('categories.id', $managedCategoryIds)->wherePivotNull('revoked_at')->orderBy('name')])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('manager.grants.index', [
            'tenants' => $tenants,
            'categories' => Category::query()->whereIn('id', $managedCategoryIds)->orderBy('name')->get(['id', 'name']),
            'search' => $search,
            'categoryId' => $categoryId,
        ]);
    }

    public function edit(Request $request, User $tenant): View
    {
        $this->ensureTenant($tenant);
        $manager = $request->user();
        $managedCategories = $manager->managedCategories()->where('categories.is_active', true)->orderBy('name')->get(['categories.id', 'categories.name', 'categories.description']);
        $managedIds = $managedCategories->pluck('id')->all();

        $selectedIds = $tenant->categories()
            ->wherePivotNull('revoked_at')
            ->whereIn('categories.id', $managedIds)
            ->pluck('categories.id')
            ->all();

        return view('manager.grants.edit', [
            'tenant' => $tenant,
            'categories' => $managedCategories,
            'selectedIds' => old('categories', $selectedIds),
        ]);
    }

    public function review(Request $request, User $tenant): View
    {
        $this->ensureTenant($tenant);
        $changes = $this->computeChanges($request, $tenant);

        $affectedReservations = $changes['removedIds'] === [] ? collect() : Reservation::query()
            ->where('owner_id', $tenant->id)
            ->where('status', 'confirmed')
            ->where('ends_at', '>', now('UTC'))
            ->whereIn('room_id', Room::query()->whereIn('category_id', $changes['removedIds'])->select('id'))
            ->with('room:id,name,code,category_id')
            ->orderBy('starts_at')
            ->get();

        return view('manager.grants.review', [
            'tenant' => $tenant,
            ...$changes,
            'affectedReservations' => $affectedReservations,
        ]);
    }

    public function update(
        Request $request,
        User $tenant,
        AccessService $accessService,
        ActivityLogger $logger,
    ): RedirectResponse {
        $this->ensureTenant($tenant);
        $manager = $request->user();
        $changes = $this->computeChanges($request, $tenant);

        if ($changes['added']->isEmpty() && $changes['removed']->isEmpty()) {
            return redirect()->route('manager.grants.index')->with('sukses', 'Tidak ada perubahan hak akses kategori.');
        }

        $revokedGrantsCount = 0;
        DB::transaction(function () use ($tenant, $manager, $changes, $accessService, &$revokedGrantsCount): void {
            $now = now('UTC');

            foreach ($changes['addedIds'] as $categoryId) {
                $exists = DB::table('category_user')
                    ->where('user_id', $tenant->id)
                    ->where('category_id', $categoryId)
                    ->exists();

                if ($exists) {
                    DB::table('category_user')
                        ->where('user_id', $tenant->id)
                        ->where('category_id', $categoryId)
                        ->update([
                            'granted_by' => $manager->id,
                            'granted_at' => $now,
                            'revoked_at' => null,
                            'updated_at' => $now,
                        ]);
                } else {
                    $tenant->categories()->attach($categoryId, [
                        'granted_by' => $manager->id,
                        'granted_at' => $now,
                        'revoked_at' => null,
                    ]);
                }
            }

            foreach ($changes['removedIds'] as $categoryId) {
                // Only revoke within manager's scope; grants managed by others remain untouched.
                DB::table('category_user')
                    ->where('user_id', $tenant->id)
                    ->where('category_id', $categoryId)
                    ->update([
                        'revoked_at' => $now,
                        'updated_at' => $now,
                    ]);

                $revokedGrantsCount += $accessService->revokeCategoryGrantsForUser(
                    $tenant,
                    $categoryId,
                    'Hak akses kategori dicabut oleh '.$manager->name,
                    $manager,
                );
            }
        });

        $addedNames = $changes['added']->pluck('name')->all();
        $removedNames = $changes['removed']->pluck('name')->all();
        $summary = collect([
            'Ditambahkan' => $addedNames,
            'Dicabut' => $removedNames,
        ])->filter()->map(fn (array $names, string $label): string => $label.': '.implode(', ', $names))->join('. ');

        $logger->record($manager, 'grant.updated', $tenant->name, $tenant, description: $summary.($revokedGrantsCount > 0 ? '. '.$revokedGrantsCount.' akses aktif dicabut.' : '.'));
        rescue(fn () => $tenant->notify(new CategoryAccessChanged($addedNames, $removedNames, $manager->name)));

        return redirect()->route('manager.grants.index')->with('sukses', 'Hak akses kategori untuk '.$tenant->name.' diperbarui.');
    }

    private function ensureTenant(User $tenant): void
    {
        abort_unless($tenant->role === 'Penyewa' && $tenant->is_active, 404);
    }

    /**
     * @return array<string, mixed>
     */
    private function computeChanges(Request $request, User $tenant): array
    {
        $manager = $request->user();
        $managedIds = $manager->managedCategories()->where('categories.is_active', true)->pluck('categories.id')->map(fn ($id): int => (int) $id)->all();

        $validated = $request->validate([
            'categories' => ['array'],
            'categories.*' => ['integer', 'distinct'],
        ]);

        // Silently ignore any category ID outside this manager's scope (never grant/revoke others' scopes).
        $submittedIds = array_values(array_intersect(array_map('intval', $validated['categories'] ?? []), $managedIds));
        $currentIds = $tenant->categories()
            ->wherePivotNull('revoked_at')
            ->whereIn('categories.id', $managedIds)
            ->pluck('categories.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $addedIds = array_values(array_diff($submittedIds, $currentIds));
        $removedIds = array_values(array_diff($currentIds, $submittedIds));

        return [
            'selectedIds' => $submittedIds,
            'addedIds' => $addedIds,
            'removedIds' => $removedIds,
            'added' => Category::query()->whereIn('id', $addedIds)->orderBy('name')->get(['id', 'name']),
            'removed' => Category::query()->whereIn('id', $removedIds)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
