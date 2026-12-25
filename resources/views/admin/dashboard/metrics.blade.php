@php
    $devices = $metrics['devices'];
    $tiles = [];

    $tiles[] = [
        'key' => 'today', 'label' => 'Reservasi Hari Ini', 'icon' => 'calendar',
        'url' => route('admin.reservations.index', ['waktu' => 'hari-ini']),
        'value' => $metrics['today'], 'note' => 'Dikonfirmasi atau selesai hari ini',
    ];
    $tiles[] = [
        'key' => 'ongoing', 'label' => 'Sedang Berlangsung', 'icon' => 'history',
        'url' => route('admin.reservations.index', ['waktu' => 'berlangsung']),
        'value' => $metrics['ongoing'], 'note' => 'Berdasarkan jadwal saat ini',
    ];

    $deviceTile = [
        'key' => 'devices', 'label' => 'Perangkat Terhubung', 'icon' => 'wifi',
        'url' => route('admin.devices.index', ['status' => 'terhubung']),
        'value' => null, 'note' => 'Data tidak tersedia',
    ];
    if ($devices !== null) {
        if ($devices['enabled'] === 0) {
            $deviceTile['text'] = 'Belum ada perangkat';
            $deviceTile['url'] = route('admin.devices.index');
            $deviceTile['note'] = 'Daftarkan perangkat pertama';
        } elseif (! $devices['available']) {
            $deviceTile['icon'] = 'wifi-off';
            $deviceTile['note'] = ($devices['problem']['title'] ?? 'Data telemetri tidak masuk').' · '.$devices['enabled'].' perangkat terdaftar';
        } else {
            $deviceTile['value'] = $devices['connected'].'/'.$devices['enabled'];
            $deviceTile['note'] = $devices['problem'] ? 'Pembacaan mungkin usang' : 'Terhubung dari perangkat aktif';
        }
    }
    $tiles[] = $deviceTile;

    $tiles[] = [
        'key' => 'reports', 'label' => 'Laporan Terbuka', 'icon' => 'inbox',
        'url' => route('admin.reports.index', ['status' => 'terbuka']),
        'value' => $metrics['reports'], 'note' => 'Berstatus Baru atau Diproses',
    ];
@endphp
<ul class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-6">
    @foreach ($tiles as $tile)
        <li>
            <a href="{{ $tile['url'] }}" class="card flex h-full flex-col gap-1 p-4 transition-colors hover:border-brand" data-focus-key="metric-{{ $tile['key'] }}">
                <span class="flex items-center justify-between gap-2 text-sm text-ink-muted">
                    {{ $tile['label'] }}
                    <x-icon :name="$tile['icon']" class="size-4.5" />
                </span>
                @if (isset($tile['text']))
                    <span class="py-1 text-lg font-bold">{{ $tile['text'] }}</span>
                @else
                    <span class="text-3xl font-bold tabular-nums">
                        @if ($tile['value'] === null)
                            <span aria-hidden="true">—</span><span class="sr-only">tidak tersedia</span>
                        @else
                            {{ $tile['value'] }}
                        @endif
                    </span>
                @endif
                <span @class(['text-xs', 'font-semibold text-amber-800' => $tile['value'] === null && ! isset($tile['text']), 'text-ink-muted' => $tile['value'] !== null || isset($tile['text'])])>
                    {{ $tile['value'] === null && $tile['key'] !== 'devices' ? 'Data tidak tersedia' : $tile['note'] }}
                </span>
            </a>
        </li>
    @endforeach
</ul>
