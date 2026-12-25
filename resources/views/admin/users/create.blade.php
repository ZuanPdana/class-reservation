@extends('layouts.admin')

@section('title', 'Tambah Pengguna')

@section('content')
<a href="{{ route('admin.users.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke daftar pengguna</a>
<h1 class="page-title mt-2">Tambah Pengguna</h1>

<form method="POST" action="{{ route('admin.users.store') }}" class="card mt-4 grid max-w-xl gap-4 p-5">
    @csrf
    <div>
        <label for="name" class="label">Nama lengkap</label>
        <input id="name" name="name" class="input" value="{{ old('name') }}" required maxlength="255" autocomplete="off">
        @error('name')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="email" class="label">Email (identitas akun)</label>
        <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required maxlength="255" autocomplete="off">
        @error('email')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <fieldset>
        <legend class="label">Peran</legend>
        <div class="flex flex-wrap gap-4 text-sm">
            @foreach (['Penyewa', 'Pengelola'] as $role)
                <label class="flex items-center gap-2"><input type="radio" name="role" value="{{ $role }}" class="accent-brand" @checked(old('role', 'Penyewa') === $role) required> {{ $role }}</label>
            @endforeach
        </div>
        @error('role')<p class="field-error">{{ $message }}</p>@enderror
    </fieldset>
    <p class="flex items-start gap-2 text-sm text-ink-muted"><x-icon name="key" class="size-4" /> Pemilik akun menerima tautan untuk mengatur kata sandinya sendiri. Admin tidak melihat kata sandi.</p>
    <div class="flex gap-2">
        <button type="submit" class="btn btn-primary">Simpan Pengguna</button>
        <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Batal</a>
    </div>
</form>
@endsection
