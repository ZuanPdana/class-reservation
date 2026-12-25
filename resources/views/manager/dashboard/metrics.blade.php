@php
    $tiles = [
        [
            'key' => 'rooms',
            'label' => 'Ruang Dikelola',
            'icon' => 'door',
            'url' => route('manager.rooms.index'),
            'value' => $metrics['rooms'],
            'note' => 'Dalam cakupan pengelolaan Anda',
            'tone' => 'normal',
        ],
        [
            'key' => 'today',
            'label' => 'Reservasi Hari Ini',
            'icon' => 'calendar',
            'url' => route('manager.reservations.index', ['waktu' => 'hari-ini']),
            'value' => $metrics['today'],
            'note' => 'Dikonfirmasi atau selesai hari ini',
            'tone' => 'normal',
        ],
        [
            'key' => 'ongoing',
            'label' => 'Sedang Berlangsung',
            'icon' => 'history',
            'url' => route('manager.reservations.index', ['waktu' => 'berlangsung']),
            'value' => $metrics['ongoing'],
            'note' => 'Berdasarkan jadwal saat ini',
            'tone' => 'normal',
        ],
        [
            'key' => 'door-alerts',
            'label' => 'Peringatan Pintu',
            'icon' => $metrics['doorAlerts'] > 0 ? 'alert' : 'check',
            'url' => route('manager.doors.index'),
            'value' => $metrics['doorAlerts'],
            'note' => $metrics['doorAlerts'] > 0 ? 'Insiden pintu belum ditutup' : 'Semua pintu terpantau aman',
            'tone' => $metrics['doorAlerts'] > 0 ? 'danger' : 'normal',
        ],
    ];
@endphp
<ul class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-6">
    @foreach ($tiles as $tile)
        <li>
            <a href="{{ $tile['url'] }}" @class(['card flex h-full flex-col gap-1 p-4 transition-colors hover:border-brand', 'border-red-300 bg-red-50/40' => $tile['tone'] === 'danger']) data-focus-key="metric-{{ $tile['key'] }}">
                <span class="flex items-center justify-between gap-2 text-sm text-ink-muted">
                    {{ $tile['label'] }}
                    <x-icon :name="$tile['icon']" @class(['size-4.5', 'text-red-700' => $tile['tone'] === 'danger']) />
                </span>
                <span @class(['text-3xl font-bold tabular-nums', 'text-red-800' => $tile['tone'] === 'danger'])>{{ $tile['value'] }}</span>
                <span class="text-xs text-ink-muted">{{ $tile['note'] }}</span>
            </a>
        </li>
    @endforeach
</ul>
