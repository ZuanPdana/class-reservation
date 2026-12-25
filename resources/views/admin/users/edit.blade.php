@extends('layouts.admin')

@section('title', 'Kelola '.$account->name)

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke daftar pengguna</a>
<div class="mt-2 flex flex-wrap items-center gap-3">
    <h1 class="page-title">{{ $account->name }}</h1>
    <span @class(['badge', 'badge-brand' => $account->is_active, 'badge-neutral' => ! $account->is_active])>{{ $account->is_active ? 'Aktif' : 'Nonaktif' }}</span>
</div>

<div class="mt-4 grid gap-6 lg:grid-cols-2">
    <form method="POST" action="{{ route('admin.users.update', $account) }}" class="card grid gap-4 p-5">
        @csrf
        @method('PUT')
        <h2 class="section-title">Data akun</h2>
        <div>
            <label for="name" class="label">Nama lengkap</label>
            <input id="name" name="name" class="input" value="{{ old('name', $account->name) }}" required maxlength="255">
            @error('name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="email" class="label">Email</label>
            <input id="email" name="email" type="email" class="input" value="{{ old('email', $account->email) }}" required maxlength="255">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <dl class="grid grid-cols-[9rem_1fr] gap-1 text-sm">
            <dt class="text-ink-muted">Peran</dt><dd>{{ $account->role }} <span class="text-ink-muted">(tidak dapat diubah)</span></dd>
            <dt class="text-ink-muted">Masuk terakhir</dt><dd>{{ $account->last_login_at ? LocalTime::dateTime($account->last_login_at) : 'Belum pernah' }}</dd>
        </dl>
        <button type="submit" class="btn btn-primary w-fit">Simpan Perubahan</button>
    </form>

    <div class="grid content-start gap-6">
        <section class="card p-5">
            @if ($account->role === 'Pengelola')
                <h2 class="section-title">Cakupan pengelolaan</h2>
                <p class="mt-2 text-sm">Ruangan: {{ $account->managedRooms->pluck('name')->join(', ') ?: 'belum ada' }}</p>
                <p class="text-sm">Kategori: {{ $account->managedCategories->pluck('name')->join(', ') ?: 'belum ada' }}</p>
                <a href="{{ route('admin.scopes.edit', $account) }}" class="btn btn-secondary btn-sm mt-3">Atur cakupan</a>
            @else
                <h2 class="section-title">Izin kategori</h2>
                <p class="mt-2 text-sm">{{ $account->categories->pluck('name')->join(', ') ?: 'Belum ada izin kategori.' }}</p>
                <p class="mt-1 text-xs text-ink-muted">Izin kategori diberikan oleh Pengelola ruangan.</p>
            @endif
        </section>

        <section class="card p-5">
            <h2 class="section-title">Akses akun</h2>
            <div class="mt-3 flex flex-wrap gap-2">
                @if ($account->is_active)
                    <form method="POST" action="{{ route('admin.users.password-link', $account) }}" data-confirm="Kirim tautan atur kata sandi ke {{ $account->email }}?">
                        @csrf
                        <button type="submit" class="btn btn-secondary"><x-icon name="key" class="size-4" /> Kirim tautan kata sandi</button>
                    </form>
                    <a href="{{ route('admin.users.deactivation', $account) }}" class="btn btn-danger"><x-icon name="ban" class="size-4" /> Nonaktifkan</a>
                @else
                    <form method="POST" action="{{ route('admin.users.activate', $account) }}" data-confirm="Aktifkan kembali akun {{ $account->name }}?">
                        @csrf
                        <button type="submit" class="btn btn-primary">Aktifkan Kembali</button>
                    </form>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection
