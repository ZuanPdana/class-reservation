<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <label for="code" class="label">Kode ruang</label>
        <input id="code" name="code" type="text" maxlength="32" value="{{ old('code', $room?->code) }}" required class="input uppercase" placeholder="Misal: KLS-101">
        @error('code')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="name" class="label">Nama ruang</label>
        <input id="name" name="name" type="text" maxlength="120" value="{{ old('name', $room?->name) }}" required class="input" placeholder="Misal: Ruang Kelas 101">
        @error('name')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="category_id" class="label">Kategori ruang</label>
        <select id="category_id" name="category_id" required class="input">
            <option value="">Pilih kategori</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((int) old('category_id', $room?->category_id) === $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        @error('category_id')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="status" class="label">Status operasional</label>
        <select id="status" name="status" required class="input">
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}" @selected(old('status', $room?->status ?? 'active') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @error('status')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="building" class="label">Gedung</label>
        <input id="building" name="building" type="text" maxlength="100" value="{{ old('building', $room?->building) }}" class="input" placeholder="Misal: Gedung Utama">
    </div>
    <div>
        <label for="floor" class="label">Lantai</label>
        <input id="floor" name="floor" type="text" maxlength="50" value="{{ old('floor', $room?->floor) }}" class="input" placeholder="Misal: Lantai 1">
    </div>
    <div>
        <label for="room_number" class="label">Nomor ruang</label>
        <input id="room_number" name="room_number" type="text" maxlength="50" value="{{ old('room_number', $room?->room_number) }}" class="input" placeholder="Misal: 101">
    </div>
    <div>
        <label for="capacity" class="label">Kapasitas (opsional)</label>
        <input id="capacity" name="capacity" type="number" min="1" max="5000" value="{{ old('capacity', $room?->capacity) }}" class="input" placeholder="Misal: 40">
        @error('capacity')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div class="sm:col-span-2">
        <label for="location" class="label">Keterangan lokasi (opsional)</label>
        <input id="location" name="location" type="text" maxlength="150" value="{{ old('location', $room?->location) }}" class="input" placeholder="Misal: Sayap Timur">
    </div>
    <div class="sm:col-span-2">
        <label for="description" class="label">Deskripsi & fasilitas (opsional)</label>
        <textarea id="description" name="description" rows="3" maxlength="2000" class="input">{{ old('description', $room?->description) }}</textarea>
    </div>
</div>

<fieldset class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
    <legend class="section-title mb-2 w-full">Aturan Pemesanan & Akses</legend>
    <div>
        <label for="access_mode" class="label">Mode akses keypad</label>
        <select id="access_mode" name="access_mode" required class="input">
            <option value="enter" @selected(old('access_mode', $room?->access_mode ?? 'enter') === 'enter')>Enter (tekan Enter selama slot aktif)</option>
            <option value="code" @selected(old('access_mode', $room?->access_mode) === 'code')>Kode TOTP (kode sekali, lalu * sampai reservasi berakhir)</option>
        </select>
        @error('access_mode')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="door_grace_seconds" class="label">Masa tenggang pintu terbuka (detik)</label>
        <input id="door_grace_seconds" name="door_grace_seconds" type="number" min="5" max="600" value="{{ old('door_grace_seconds', $room?->door_grace_seconds ?? 30) }}" required class="input">
        @error('door_grace_seconds')<p class="field-error">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="booking_window_days" class="label">Jendela pemesanan (hari ke depan)</label>
        <input id="booking_window_days" name="booking_window_days" type="number" min="1" max="365" value="{{ old('booking_window_days', $room?->booking_window_days ?? 30) }}" required class="input">
    </div>
    <div>
        <label for="minimum_notice_minutes" class="label">Pemberitahuan minimum (menit)</label>
        <input id="minimum_notice_minutes" name="minimum_notice_minutes" type="number" min="0" max="10080" value="{{ old('minimum_notice_minutes', $room?->minimum_notice_minutes ?? 0) }}" required class="input">
    </div>
    <div>
        <label for="cutoff_minutes" class="label">Batas akhir pemesanan / cutoff (menit)</label>
        <input id="cutoff_minutes" name="cutoff_minutes" type="number" min="0" max="10080" value="{{ old('cutoff_minutes', $room?->cutoff_minutes ?? 0) }}" required class="input">
    </div>
    <div>
        <label for="max_duration_minutes" class="label">Durasi maksimum (menit)</label>
        <input id="max_duration_minutes" name="max_duration_minutes" type="number" min="15" max="1440" value="{{ old('max_duration_minutes', $room?->max_duration_minutes ?? 120) }}" required class="input">
    </div>
    <div>
        <label for="daily_booking_limit" class="label">Kuota harian per Penyewa (kosong = tanpa batas)</label>
        <input id="daily_booking_limit" name="daily_booking_limit" type="number" min="1" max="50" value="{{ old('daily_booking_limit', $room?->daily_booking_limit) }}" class="input">
    </div>
</fieldset>
