<?php

namespace App\Http\Controllers\Manager;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Request $request): View
    {
        $manager = $request->user();
        $search = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();

        $categories = Category::query()
            ->whereIn('id', $manager->managedCategories()->pluck('categories.id'))
            ->when($status === 'aktif', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'arsip', fn (Builder $q) => $q->where('is_active', false))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->whereLike('name', $term)->orWhereLike('description', $term));
            })
            ->withCount([
                'rooms',
                'users as active_users_count' => fn (Builder $q) => $q->wherePivotNull('revoked_at'),
            ])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('manager.categories.index', [
            'categories' => $categories,
            'search' => $search,
            'status' => in_array($status, ['aktif', 'arsip'], true) ? $status : null,
        ]);
    }

    public function create(): View
    {
        return view('manager.categories.form', ['category' => new Category(['is_active' => true])]);
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $manager = $request->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah digunakan.',
        ]);

        $slug = $this->uniqueSlug($validated['name']);
        $category = DB::transaction(function () use ($manager, $validated, $slug): Category {
            $category = Category::create([
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'is_active' => true,
            ]);
            $category->managers()->syncWithoutDetaching([$manager->id]);

            return $category;
        });

        $logger->record($manager, 'category.created', $category->name, $category);

        return redirect()->route('manager.categories.index')->with('sukses', 'Kategori ruang berhasil ditambahkan.');
    }

    public function edit(Request $request, Category $category): View
    {
        $this->ensureManages($request, $category);

        return view('manager.categories.form', [
            'category' => $category->loadCount([
                'rooms',
                'users as active_users_count' => fn (Builder $q) => $q->wherePivotNull('revoked_at'),
            ]),
        ]);
    }

    public function update(Request $request, Category $category, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManages($request, $category);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
            'name.unique' => 'Nama kategori sudah digunakan.',
        ]);

        $category->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $logger->record($request->user(), 'category.updated', $category->name, $category);

        return redirect()->route('manager.categories.index')->with('sukses', 'Kategori ruang diperbarui.');
    }

    public function archive(Request $request, Category $category, ActivityLogger $logger): RedirectResponse
    {
        $this->ensureManages($request, $category);
        $category->update(['is_active' => false]);
        $logger->record($request->user(), 'category.archived', $category->name, $category);

        return redirect()->route('manager.categories.index')->with('sukses', 'Kategori diarsipkan. Riwayat ruangan dan reservasi tetap tersimpan.');
    }

    private function ensureManages(Request $request, Category $category): void
    {
        abort_unless($request->user()->managesCategory($category), 404);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'kategori';
        $slug = $base;
        $counter = 2;

        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
