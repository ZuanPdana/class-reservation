@extends('layouts.admin')

@section('title', 'Profil Saya')

@section('content')
<h1 class="page-title">Profil Saya</h1>
<p class="text-sm text-ink-muted">Perbarui informasi akun dan kata sandi Anda.</p>

<div class="mt-4 grid max-w-3xl gap-6">
    <form method="POST" action="{{ route('profile.update') }}" class="card grid gap-4 p-5">
        @csrf
        @method('PUT')
        <h2 class="section-title">Informasi Akun</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="name" class="label">Nama lengkap</label>
                <input id="name" name="name" type="text" maxlength="120" value="{{ old('name', $user->name) }}" required class="input">
                @error('name')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="email" class="label">Email</label>
                <input id="email" name="email" type="email" maxlength="150" value="{{ old('email', $user->email) }}" required class="input">
                @error('email')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="text-sm">
            <span class="text-ink-muted">Peran:</span> <span class="badge badge-brand ml-1">{{ $user->role }}</span>
        </div>
        <button type="submit" class="btn btn-primary w-fit">Simpan Profil</button>
    </form>

    <form method="POST" action="{{ route('profile.password') }}" class="card grid gap-4 p-5">
        @csrf
        @method('PUT')
        <h2 class="section-title">{{ $user->must_change_password ? 'Ganti kata sandi sementara' : 'Ubah kata sandi' }}</h2>
        @foreach ([
            'current_password' => ['Kata sandi saat ini', 'current-password'],
            'password' => ['Kata sandi baru (minimal 8 karakter)', 'new-password'],
            'password_confirmation' => ['Ulangi kata sandi baru', 'new-password'],
        ] as $field => [$label, $autocomplete])
            <div>
                <label for="{{ $field }}" class="label">{{ $label }}</label>
                <input id="{{ $field }}" name="{{ $field }}" type="password" autocomplete="{{ $autocomplete }}" required class="input">
                @error($field)<p class="field-error">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <button type="submit" class="btn btn-primary w-fit">Simpan Kata Sandi</button>
    </form>
</div>
@endsection
