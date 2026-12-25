@extends('layouts.admin')

@section('title', $report->number())

@section('content')
@use('App\Services\LocalTime')
<a href="{{ route('manager.reports.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline"><x-icon name="chevron-left" class="size-4" /> Kembali ke kotak masuk</a>
<div class="mt-2 flex flex-wrap items-center gap-3">
    <h1 class="page-title">{{ $report->subject }}</h1>
    <span @class(['badge', 'badge-warning' => $report->status === 'Baru', 'badge-info' => $report->status === 'Diproses', 'badge-brand' => $report->status === 'Selesai'])>{{ $report->status }}</span>
</div>
<p class="text-sm text-ink-muted">
    {{ $report->number() }} · {{ $report->submitter->name }} ({{ $report->submitter->role }}) · {{ LocalTime::dateTime($report->created_at) }}
    @if ($report->room) · {{ $report->room->name }} @endif
    @if ($report->reservation) · {{ $report->reservation->reference }} @endif
</p>

<div class="mt-4 max-w-3xl">
    <ol class="grid gap-3" aria-label="Percakapan">
        <li class="card p-4">
            <p class="text-sm font-semibold">{{ $report->submitter->name }} <span class="font-normal text-ink-muted">· {{ $report->type }} · {{ LocalTime::dateTime($report->created_at) }}</span></p>
            <p class="mt-1 whitespace-pre-line text-sm">{{ $report->description }}</p>
        </li>
        @foreach ($report->messages as $message)
            <li @class(['rounded-xl border p-4', 'border-brand/30 bg-brand-soft' => (int) $message->user_id === (int) auth()->id(), 'border-line bg-white' => (int) $message->user_id !== (int) auth()->id()])>
                <p class="text-sm font-semibold">{{ $message->author->name }} <span class="font-normal text-ink-muted">· {{ LocalTime::dateTime($message->created_at) }}</span></p>
                @if ($message->body)
                    <p class="mt-1 whitespace-pre-line text-sm">{{ $message->body }}</p>
                @endif
                @if ($message->status_after)
                    <p class="mt-1 text-xs text-ink-muted">Status diubah menjadi {{ $message->status_after }}.</p>
                @endif
            </li>
        @endforeach
    </ol>

    <form method="POST" action="{{ route('manager.reports.reply', $report) }}" class="card mt-4 grid gap-3 p-4">
        @csrf
        <div>
            <label for="body" class="label">Balasan untuk {{ $report->submitter->name }}</label>
            <textarea id="body" name="body" rows="4" maxlength="5000" required class="input">{{ old('body') }}</textarea>
            @error('body')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div class="flex flex-wrap items-end gap-2">
            <div>
                <label for="status" class="label">Status setelah balasan</label>
                <select id="status" name="status" class="input">
                    @foreach (\App\Models\Report::STATUSES as $option)
                        <option value="{{ $option }}" @selected(old('status', $report->status === 'Baru' ? 'Diproses' : $report->status) === $option)>{{ $option }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Kirim Balasan</button>
        </div>
    </form>

    <div class="mt-3 flex flex-wrap items-center gap-2" role="group" aria-label="Ubah status tanpa balasan">
        <span class="text-sm text-ink-muted">Ubah status tanpa balasan:</span>
        @foreach (\App\Models\Report::STATUSES as $option)
            @if ($option !== $report->status)
                <form method="POST" action="{{ route('manager.reports.status', $report) }}">
                    @csrf
                    <input type="hidden" name="status" value="{{ $option }}">
                    <button type="submit" class="btn btn-secondary btn-sm">{{ $option }}</button>
                </form>
            @endif
        @endforeach
    </div>
</div>
@endsection
