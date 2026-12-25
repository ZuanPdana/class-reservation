@extends('layouts.admin')

@section('title', 'Pengguna')

@section('content')
@use('App\Services\LocalTime')
@php
    $sortLink = function (string $column) use ($filters): string {
        $direction = $filters['urut'] === $column && $filters['arah'] === 'asc' ? 'desc' : 'asc';

        return route('admin.users.index', [...request()->query(), 'urut' => $column, 'arah' => $direction, 'page' => 1]);
    };
    $sortState = fn (string $column): string => $filters['urut'] !== $column ? 'none' : ($filters['arah'] === 'asc' ? 'ascending' : 'descending');
    $arrow = fn (string $column): string => $filters['urut'] !== $column ? '' : ($filters['arah'] === 'asc' ? '▲' : '▼');
@endphp
<div class="flex flex-wrap items-center justify-between gap-3">
    <div>
        <h1 class="page-title">Pengguna</h1>
        @if (config('mail.default') === 'log')
            <p class="text-sm text-ink-muted">Surel berjalan dalam mode simulasi: tautan kata sandi ditulis ke log aplikasi.</p>
        @endif
    </div>
    <a href="{{ route('admin.users.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah Pengguna</a>
</div>

<form method="GET" class="card mt-4 flex flex-wrap items-end gap-3 p-4" role="search">
    <div class="min-w-52 flex-1">
        <label class="label" for="q">Cari nama atau email</label>
        <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="input">
    </div>
    <div>
        <label class="label" for="peran">Peran</label>
        <select id="peran" name="peran" class="input">
            <option value="">Semua peran</option>
            @foreach (['Admin', 'Pengelola', 'Penyewa'] as $role)
                <option value="{{ $role }}" @selected($filters['peran'] === $role)>{{ $role }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="status">Status</label>
        <select id="status" name="status" class="input">
            <option value="">Semua status</option>
            <option value="aktif" @selected($filters['status'] === 'aktif')>Aktif</option>
            <option value="nonaktif" @selected($filters['status'] === 'nonaktif')>Nonaktif</option>
        </select>
    </div>
    <input type="hidden" name="urut" value="{{ $filters['urut'] }}">
    <input type="hidden" name="arah" value="{{ $filters['arah'] }}">
    <button type="submit" class="btn btn-primary">Terapkan</button>
    <a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Atur Ulang</a>
</form>

<div class="card mt-4">
    @if ($users->isEmpty())
        <p class="p-6 text-sm text-ink-muted">Tidak ada pengguna yang cocok.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <caption class="sr-only">Daftar pengguna</caption>
                <thead>
                    <tr>
                        <th scope="col" aria-sort="{{ $sortState('name') }}"><a href="{{ $sortLink('name') }}">Nama {{ $arrow('name') }}</a></th>
                        <th scope="col" aria-sort="{{ $sortState('email') }}"><a href="{{ $sortLink('email') }}">Email {{ $arrow('email') }}</a></th>
                        <th scope="col">Peran</th>
                        <th scope="col">Status</th>
                        <th scope="col" aria-sort="{{ $sortState('last_login_at') }}"><a href="{{ $sortLink('last_login_at') }}">Masuk terakhir {{ $arrow('last_login_at') }}</a></th>
                        <th scope="col"><span class="sr-only">Tindakan</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $account)
                        <tr>
                            <td class="font-semibold">{{ $account->name }}</td>
                            <td>{{ $account->email }}</td>
                            <td>{{ $account->role }}</td>
                            <td>
                                @if ($account->is_active)
                                    <span class="badge badge-brand"><x-icon name="check" class="size-3.5" />Aktif</span>
                                @else
                                    <span class="badge badge-neutral"><x-icon name="ban" class="size-3.5" />Nonaktif</span>
                                @endif
                                @if ($account->must_change_password)
                                    <span class="badge badge-warning">Belum atur kata sandi</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap tabular-nums">{{ $account->last_login_at ? LocalTime::dateTime($account->last_login_at) : 'Belum pernah' }}</td>
                            <td class="text-right">
                                @can('manage', $account)
                                    <a href="{{ route('admin.users.edit', $account) }}" class="btn btn-secondary btn-sm">Kelola<span class="sr-only"> {{ $account->name }}</span></a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
<x-pagination :paginator="$users" class="mt-4" />
@endsection
