<form method="POST" action="{{ route('admin.devices.destroy', $device) }}"
      data-confirm="Hapus perangkat {{ $device->name }} ({{ $device->device_id }})? Pasangan ruangan akan dilepas, perintah tertunda dibatalkan, dan kata sandi lokal dihapus. ID tetap tersimpan dalam riwayat dan tidak bisa dipakai ulang. Akun EMQX perlu dicabut terpisah.">
    @csrf
    @method('DELETE')
    <button type="submit" class="btn btn-danger btn-sm" aria-label="Hapus perangkat {{ $device->device_id }}">Hapus</button>
</form>
