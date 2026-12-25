@extends('layouts.app')

@section('title', 'Atur Kata Sandi')

@section('content')
<div class="mx-auto max-w-md rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
    <h1 class="text-2xl font-bold">Atur Kata Sandi</h1>
    <form method="POST" action="{{ route('password.update') }}" class="mt-6 grid gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label for="email" class="block text-sm font-medium">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="username" required class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
            @error('email')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="block text-sm font-medium">Kata sandi baru (minimal 8 karakter)</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
            @error('password')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="block text-sm font-medium">Ulangi kata sandi baru</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="mt-1 w-full rounded-md border border-slate-300 px-3 py-2">
        </div>
        <button type="submit" class="rounded-md bg-blue-700 px-4 py-2.5 font-semibold text-white hover:bg-blue-800">Simpan Kata Sandi</button>
    </form>
</div>
@endsection
