@extends('layouts.admin')

@section('title', $report->number())

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('tenant.reports.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke Laporan Saya</a>
<div class="mt-2 flex flex-wrap items-center gap-3">
    <h1 class="page-title">{{ $report->subject }}</h1>
    <span @class(['badge', 'badge-warning' => $report->status === 'Baru', 'badge-info' => $report->status === 'Diproses', 'badge-brand' => $report->status === 'Selesai'])>{{ $report->status }}</span>
</div>
<p class="text-sm text-ink-muted">
    {{ $report->number() }} · Tujuan: {{ $report->recipient?->role ?? 'Admin' }} · {{ LocalTime::dateTime($report->created_at) }}
    @if ($report->room) · {{ $report->room->name }} @endif
    @if ($report->reservation) · {{ $report->reservation->reference }} @endif
</p>

<div class="mt-4 max-w-3xl">
    <ol class="grid gap-3" aria-label="Percakapan">
        <li class="card p-4">
            <p class="text-sm font-semibold">Anda <span class="font-normal text-ink-muted">· {{ $report->type }} · {{ LocalTime::dateTime($report->created_at) }}</span></p>
            <p class="mt-1 whitespace-pre-line text-sm">{{ $report->description }}</p>
        </li>
        @foreach ($report->messages as $message)
            <li @class(['rounded-xl border p-4', 'border-brand/30 bg-brand-soft' => (int) $message->user_id !== (int) auth()->id(), 'border-line bg-white' => (int) $message->user_id === (int) auth()->id()])>
                <p class="text-sm font-semibold">{{ $message->author->name }} <span class="font-normal text-ink-muted">· {{ $message->author->role }} · {{ LocalTime::dateTime($message->created_at) }}</span></p>
                @if ($message->body)
                    <p class="mt-1 whitespace-pre-line text-sm">{{ $message->body }}</p>
                @endif
                @if ($message->status_after)
                    <p class="mt-1 text-xs text-ink-muted">Status diubah menjadi {{ $message->status_after }}.</p>
                @endif
            </li>
        @endforeach
    </ol>

    <form method="POST" action="{{ route('tenant.reports.reply', $report) }}" class="card mt-4 grid gap-3 p-4">
        @csrf
        <div>
            <label for="body" class="label">Tambahkan balasan</label>
            <textarea id="body" name="body" rows="3" maxlength="5000" required class="input">{{ old('body') }}</textarea>
            @error('body')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn btn-primary w-fit">Kirim Balasan</button>
    </form>
</div>
@endsection
