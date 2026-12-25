@props(['current'])
<ol class="flex flex-wrap gap-2 text-sm" aria-label="Langkah pembuatan reservasi">
    @foreach ([1 => 'Pilih Penyewa', 2 => 'Pilih Jadwal', 3 => 'Konfirmasi'] as $step => $label)
        <li @class(['flex items-center gap-2 rounded-full border px-3 py-1', 'border-brand bg-brand-soft font-semibold text-brand-strong' => $step === $current, 'border-line bg-white text-ink-muted' => $step !== $current]) @if ($step === $current) aria-current="step" @endif>
            <span class="grid size-5 place-items-center rounded-full bg-white text-xs tabular-nums ring-1 ring-current">{{ $step }}</span>
            {{ $label }}
        </li>
    @endforeach
</ol>
