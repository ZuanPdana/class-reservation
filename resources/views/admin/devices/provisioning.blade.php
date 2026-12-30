<section id="firmware-title" x-data="provisioning" class="card mt-6 min-w-0 overflow-hidden"
    data-firmware="{{ route('admin.devices.firmware', $device) }}"
    data-settings="{{ route('admin.devices.provision', $device) }}"
    data-status="{{ route('admin.devices.provision-status', $device) }}"
    data-room="{{ $pairing?->room_id }}" data-revision="{{ $pairing?->pairing_revision }}" data-username="{{ $device->mqtt_username }}"
    data-host="{{ $broker?->host ?? config('emqx.host') }}" data-port="{{ $broker?->port ?? config('emqx.port') }}">
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line p-5">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-brand">USB · ESP32-S3 · 16 MB</p>
            <h2 class="section-title mt-1">Provisioning & Firmware Flasher</h2>
        </div>
        <span class="badge" :class="status === 'Failed' ? 'badge-danger' : status === 'Online' ? 'badge-success' : connected ? 'badge-brand' : 'badge-neutral'" x-text="status">Disconnected</span>
    </div>
    <div class="grid min-w-0 gap-6 p-5 xl:grid-cols-5">
        <div class="min-w-0 xl:col-span-2">
            <h3 class="font-semibold">Koneksi USB</h3>
            <p class="mt-1 text-sm text-ink-muted">Tutup Serial Monitor lain. Untuk board baru, unggah firmware sekali. Pastikan pintu tidak sedang digunakan.</p>
            <p x-show="!supported" x-cloak class="mt-3 text-sm text-red-700">Gunakan Chrome atau Edge desktop melalui HTTPS atau localhost.</p>
            <div class="mt-4 flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary" @click="run('connect')" :disabled="busy || !supported || connected">Connect ESP32</button>
                <button type="button" class="btn btn-secondary" @click="run('disconnect')" :disabled="busy || !connected">Disconnect</button>
                <button type="button" class="btn btn-secondary" @click="run('flash')" :disabled="busy || !connected">Upload Firmware</button>
                <button type="button" class="btn btn-secondary" @click="run('restart')" :disabled="busy || !connected">Restart Device</button>
            </div>
            <div class="mt-5 flex items-center gap-3">
                <progress class="h-2 w-full accent-teal-700" aria-label="Progres unggah" max="100" :value="progress"></progress>
                <span class="font-mono text-xs" x-text="progress + '%'">0%</span>
            </div>
            <p role="status" class="mt-2 text-sm" :class="status === 'Failed' ? 'text-red-700' : 'text-ink-muted'" x-text="message"></p>
            <div class="mt-5 flex items-center justify-between">
                <h3 class="font-semibold">Serial Monitor</h3>
                <button type="button" class="text-xs font-semibold text-brand" @click="logs = []">Bersihkan</button>
            </div>
            <pre x-ref="monitor" class="mt-2 h-44 overflow-auto rounded-lg bg-slate-950 p-3 font-mono text-xs leading-5 whitespace-pre-wrap break-all text-teal-200" x-text="logs.join('\n') || 'Menunggu pesan perangkat…'"></pre>
            <details class="mt-4 text-sm">
                <summary class="cursor-pointer font-semibold">Pemulihan perangkat</summary>
                <p class="my-2 text-ink-muted">Jika jaringan gagal, sambungkan USB lalu terapkan ulang konfigurasi. Reset menghapus konfigurasi lokal dan memulai ulang board.</p>
                <button class="btn btn-danger btn-sm" type="button" :disabled="busy || !connected" @click="run('reset')">Factory Reset</button>
            </details>
        </div>
        <div class="min-w-0 xl:col-span-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="font-semibold">Identitas & jaringan</h3>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="busy || !connected" @click="run('scan')">Pindai Wi-Fi</button>
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="label">Device ID
                    <select class="input" @change="window.location.assign($event.target.value)" :disabled="busy">
                        @foreach ($usbDevices as $option)
                            <option value="{{ route('admin.devices.show', $option) }}#firmware-title" @selected($option->is($device))>{{ $option->device_id }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="label">Room ID · <a href="#pairing-title" class="text-brand underline">Atur pasangan</a>
                    <input readonly class="input" value="{{ $pairing ? $pairing->room_id.' · '.$pairing->room->name : 'Belum dipasangkan' }}">
                </label>
                <label class="label">Wi-Fi SSID
                    <input class="input" x-model="ssid" maxlength="32" placeholder="Nama jaringan 2,4 GHz" autocomplete="off">
                </label>
                <label class="label">Wi-Fi Password
                    <span class="flex items-center gap-2">
                        <input type="password" :type="showWifi ? 'text' : 'password'" x-model="wifi" maxlength="63" autocomplete="new-password" class="input min-w-0">
                        <button type="button" class="text-xs text-brand" @click="showWifi = !showWifi" x-text="showWifi ? 'Sembunyikan' : 'Lihat'"></button>
                    </span>
                </label>
                <div x-show="networks.length" class="flex flex-wrap gap-2 sm:col-span-2">
                    <template x-for="network in networks" :key="network.ssid">
                        <button type="button" class="btn btn-secondary btn-sm" @click="ssid = network.ssid" x-text="network.ssid + ' · ' + network.rssi + ' dBm'"></button>
                    </template>
                </div>
                <label class="label">MQTT Broker Host<input readonly class="input" x-model="host"></label>
                <label class="label">MQTT Port · TLS<input readonly class="input" x-model="mqttPort"></label>
                <p role="alert" x-show="authError" x-cloak x-text="authError" class="rounded-lg bg-red-50 p-3 text-sm text-red-800 sm:col-span-2"></p>
                <div class="sm:col-span-2">
                    <p class="mb-2 text-sm">Client ID <strong class="font-mono">{{ $device->mqtt_client_id }}</strong></p>
                    <label class="flex items-center gap-2 text-sm font-semibold">
                        <input type="checkbox" x-model="manualMqtt" :disabled="busy" @change="showMqtt = false; secret = manualPassword = ''; username = $root.dataset.username">
                        Gunakan kredensial EMQX manual
                    </label>
                    <p class="mt-1 text-xs text-ink-muted" x-text="manualMqtt ? 'Isi akun perangkat yang terdaftar di EMQX. Data manual hanya dikirim ke board melalui USB. Pilih opsi ini lagi setiap menerapkan konfigurasi.' : 'Menggunakan kredensial terakhir dari website. Rotasi di website tidak mengubah kata sandi di EMQX.'"></p>
                </div>
                <label class="label">MQTT Username<input :readonly="!manualMqtt" :disabled="busy" class="input" x-model="username" autocomplete="off" maxlength="79"></label>
                <label class="label">MQTT Password
                    <span class="flex items-center gap-2">
                        <input x-show="!manualMqtt" readonly class="input min-w-0" type="password" :type="showMqtt ? 'text' : 'password'" :value="showMqtt ? secret : ''" placeholder="Dari kredensial perangkat">
                        <input x-show="manualMqtt" x-cloak class="input min-w-0" type="password" :type="showMqtt ? 'text' : 'password'" x-model="manualPassword" autocomplete="new-password" maxlength="256" :disabled="busy" placeholder="Kata sandi akun EMQX">
                        <button type="button" :disabled="busy" class="text-xs text-brand" @click="reveal()" x-text="showMqtt ? 'Sembunyikan' : 'Lihat'"></button>
                    </span>
                </label>
            </div>
            <p class="mt-4 text-sm text-ink-muted">Host dan port mengikuti pengaturan EMQX. Samakan akun perangkat di broker. Wi-Fi dikirim langsung lewat USB dan tersimpan di NVS board tanpa enkripsi.</p>
            @if (! $pairing || ! $device->getRawOriginal('mqtt_password_encrypted'))
                <p class="mt-3 text-sm text-amber-800">Pasangkan ruangan dan buat kredensial perangkat sebelum menerapkan konfigurasi.</p>
            @else
                <button class="btn btn-primary mt-4" type="button" :disabled="busy || !connected || !ssid" @click="run('save')">Apply Configuration</button>
            @endif
        </div>
    </div>
</section>
