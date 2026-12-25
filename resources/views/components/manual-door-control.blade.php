@props(['room'])
<div x-data="manualDoorControl(@js(route('doors.control.status', $room)), @js(route('doors.control.store', $room)))" class="grid gap-2 text-sm">
    <div class="flex flex-wrap gap-1.5">
        <span class="badge badge-neutral"><x-icon name="wifi" class="size-3.5" /><span x-text="state.connectivity">Memuat konektivitas...</span></span>
        <span class="badge" :class="state.door === 'Pintu Tertutup' ? 'badge-brand' : (state.door === 'Pintu Terbuka' ? 'badge-warning' : 'badge-neutral')"><x-icon name="door" class="size-3.5" /><span x-text="state.door">Status Tidak Diketahui</span></span>
        <span class="badge badge-neutral"><x-icon name="lock" class="size-3.5" />Status Kunci Tidak Diketahui</span>
    </div>
    <p class="text-xs text-ink-muted">Sensor Hall terakhir: <span x-text="state.sensor_at">Memuat...</span></p>
    <p class="text-xs text-ink-muted" x-show="state.command" x-cloak>Perintah terakhir: <span x-text="state.command?.action === 'lock' ? 'Kunci Pintu' : 'Buka Kunci'"></span> ? <span x-text="state.command?.result"></span></p>
    <div class="flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary btn-sm" disabled :disabled="!ready || !state.connected || state.busy || sending" @click="choose('unlock')"><x-icon name="unlock" class="size-4" /> Buka Kunci</button>
        <button type="button" class="btn btn-danger-solid btn-sm" disabled :disabled="!ready || !state.connected || state.busy || sending || !state.lock_supported || !state.can_lock" @click="choose('lock')"><x-icon name="lock" class="size-4" /> Kunci Pintu</button>
    </div>
    <p x-show="ready && !state.lock_supported" x-cloak class="text-xs text-ink-muted">Kunci Pintu belum tersedia: dukungan firmware belum dikonfirmasi.</p>
    <p x-show="ready && state.lock_supported && !state.can_lock" x-cloak class="text-xs text-ink-muted">Pintu harus tertutup dan sensor Hall harus memiliki data terbaru.</p>
    <p x-show="message" x-cloak role="status" class="text-xs font-medium" :class="error ? 'text-red-700' : 'text-brand-strong'" x-text="message"></p>
    <dialog x-ref="confirm" class="rounded-xl p-5 shadow-xl backdrop:bg-black/40">
        <form @submit.prevent="send()" class="grid max-w-md gap-3">
            <h2 class="text-lg font-semibold" x-text="action === 'lock' ? 'Konfirmasi Kunci Pintu' : 'Konfirmasi Buka Kunci'"></h2>
            <p>Perintah akan dikirim ke perangkat ruangan {{ $room->name }}.</p>
            <label class="label">Alasan <input class="input mt-1" x-model="reason" maxlength="500" required></label>
            <div class="flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary" :disabled="sending"><span x-text="sending ? 'Mengirim...' : 'Konfirmasi'"></span></button>
                <button type="button" class="btn btn-secondary" :disabled="sending" @click="$refs.confirm.close()">Batal</button>
            </div>
        </form>
    </dialog>
</div>
