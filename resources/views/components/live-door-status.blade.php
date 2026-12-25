@props(['url'])
<div x-data="liveDoorStatus(@js($url))">
    {{ $slot }}
    <p x-show="failed" x-cloak class="mt-2 text-xs font-medium text-red-700" role="status">Status pintu gagal diperbarui. Data sebelumnya tetap ditampilkan.</p>
</div>
