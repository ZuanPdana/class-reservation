<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountLifecycle;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountController extends Controller
{
    private const SORTABLE = ['name', 'email', 'last_login_at', 'created_at'];

    public function index(Request $request): View
    {
        $filters = [
            'q' => $request->string('q')->trim()->toString(),
            'peran' => in_array($request->query('peran'), ['Admin', 'Pengelola', 'Penyewa'], true) ? $request->query('peran') : null,
            'status' => in_array($request->query('status'), ['aktif', 'nonaktif'], true) ? $request->query('status') : null,
            'urut' => in_array($request->query('urut'), self::SORTABLE, true) ? $request->query('urut') : 'name',
            'arah' => $request->query('arah') === 'desc' ? 'desc' : 'asc',
        ];

        return view('admin.users.index', [
            'filters' => $filters,
            'users' => User::query()
                ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                    $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                    $query->where(fn (Builder $query) => $query->whereLike('name', $term)->orWhereLike('email', $term));
                })
                ->when($filters['peran'], fn (Builder $query, string $role) => $query->where('role', $role))
                ->when($filters['status'], fn (Builder $query, string $status) => $query->where('is_active', $status === 'aktif'))
                ->orderBy($filters['urut'], $filters['arah'])
                ->orderBy('id')
                ->paginate(15)
                ->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.create');
    }

    public function store(Request $request, ActivityLogger $logger): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(['Pengelola', 'Penyewa'])],
        ], [
            'email.unique' => 'Email sudah digunakan akun lain.',
            'role.in' => 'Pilih peran Pengelola atau Penyewa.',
        ]);

        // The Admin never sees a password; the owner sets one through the emailed link.
        $user = User::create([
            ...$validated,
            'password' => Str::random(40),
            'is_active' => true,
            'must_change_password' => true,
        ]);

        $logger->record($request->user(), 'account.created', $user->name.' ('.$user->role.')', $user);
        $sent = $this->sendLink($user);

        return redirect()->route('admin.users.index')->with(
            $sent ? 'sukses' : 'peringatan',
            $sent
                ? 'Akun '.$user->name.' dibuat. Tautan atur kata sandi dikirim ke '.$user->email.'.'
                : 'Akun '.$user->name.' dibuat, tetapi tautan gagal dikirim. Kirim ulang dari halaman akun.',
        );
    }

    public function edit(User $user): View
    {
        Gate::authorize('manage', $user);

        return view('admin.users.edit', [
            'account' => $user->load([
                'categories' => fn ($query) => $query->wherePivotNull('revoked_at'),
                'managedRooms',
                'managedCategories',
            ]),
        ]);
    }

    public function update(Request $request, User $user, ActivityLogger $logger): RedirectResponse
    {
        Gate::authorize('manage', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
        ], [
            'email.unique' => 'Email sudah digunakan akun lain.',
        ]);

        $previousEmail = $user->email;
        $user->fill($validated);
        $changed = array_keys($user->getDirty());

        if ($changed === []) {
            return back()->with('sukses', 'Tidak ada perubahan.');
        }

        // A reset link sent to the old address must stop working.
        if (in_array('email', $changed, true)) {
            Password::deleteToken($user->replicate()->forceFill(['email' => $previousEmail]));
        }
        $user->save();

        $logger->record($request->user(), 'account.updated', $user->name.' ('.$user->role.')', $user, description: 'Mengubah: '.implode(', ', array_map(
            fn (string $field): string => $field === 'name' ? 'nama' : 'email',
            $changed,
        )));

        return back()->with('sukses', 'Akun diperbarui.');
    }

    public function deactivation(User $user, AccountLifecycle $lifecycle): View|RedirectResponse
    {
        Gate::authorize('manage', $user);

        if (! $user->is_active) {
            return redirect()->route('admin.users.edit', $user)->with('peringatan', 'Akun sudah nonaktif.');
        }

        return view('admin.users.deactivate', [
            'account' => $user,
            'reservations' => $lifecycle->affectedReservations($user),
            'orphanedRooms' => $user->role === 'Pengelola' ? $lifecycle->orphanedRooms($user) : collect(),
        ]);
    }

    public function deactivate(Request $request, User $user, AccountLifecycle $lifecycle, ActivityLogger $logger): RedirectResponse
    {
        Gate::authorize('manage', $user);
        $request->validate(['konfirmasi' => ['accepted']], [
            'konfirmasi.accepted' => 'Centang pernyataan bahwa Anda memahami dampaknya.',
        ]);

        if (! $user->is_active) {
            return redirect()->route('admin.users.index')->with('peringatan', 'Akun sudah nonaktif.');
        }

        $result = $lifecycle->deactivate($request->user(), $user);
        $summary = $result['cancelled'].' reservasi mendatang dibatalkan, '.$result['revoked'].' akses dicabut';
        $logger->record($request->user(), 'account.deactivated', $user->name.' ('.$user->role.')', $user, description: $summary.'.');

        return redirect()->route('admin.users.index')->with('sukses', 'Akun '.$user->name.' dinonaktifkan. '.$summary.'.');
    }

    public function activate(Request $request, User $user, ActivityLogger $logger): RedirectResponse
    {
        Gate::authorize('manage', $user);

        if (! $user->is_active) {
            $user->forceFill(['is_active' => true])->save();
            $logger->record($request->user(), 'account.reactivated', $user->name.' ('.$user->role.')', $user);
        }

        return back()->with('sukses', 'Akun '.$user->name.' aktif kembali. Reservasi yang sebelumnya dibatalkan tidak dipulihkan.');
    }

    public function passwordLink(Request $request, User $user, ActivityLogger $logger): RedirectResponse
    {
        Gate::authorize('manage', $user);

        if (! $user->is_active) {
            return back()->with('peringatan', 'Aktifkan akun sebelum mengirim tautan.');
        }

        if (! $this->sendLink($user)) {
            return back()->with('peringatan', 'Tautan belum dapat dikirim. Tunggu satu menit lalu coba lagi.');
        }

        $logger->record($request->user(), 'account.password_link', $user->name.' ('.$user->role.')', $user);

        return back()->with('sukses', 'Tautan atur kata sandi dikirim ke '.$user->email.'.');
    }

    private function sendLink(User $user): bool
    {
        return rescue(
            fn (): bool => Password::sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT,
            false,
        );
    }
}
