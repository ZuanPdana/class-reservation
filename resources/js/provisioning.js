const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
const hex = bytes => Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
const encoder = new TextEncoder();

async function request(url, options = {}) {
    const response = await fetch(url, {
        cache: 'no-store', redirect: 'error', ...options,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, ...options.headers },
    });
    if (!response.ok) {
        const data = await response.json().catch(() => ({}));
        throw new Error(response.status === 409 ? data.message : 'Permintaan admin gagal (HTTP ' + response.status + ').');
    }
    return response;
}

async function firmware(url) {
    const images = await (await request(url)).json();
    if (images.map(item => item.address).join() !== '0,32768,57344,65536') throw new Error('Tabel firmware tidak sesuai.');
    return Promise.all(images.map(async image => {
        const file = new URL(url);
        file.searchParams.set('file', image.file);
        const data = new Uint8Array(await (await request(file)).arrayBuffer());
        const digest = hex(new Uint8Array(await crypto.subtle.digest('SHA-256', data)));
        if (digest !== image.sha256) throw new Error('Berkas berubah. Muat ulang halaman.');
        return { address: image.address, data };
    }));
}

export default function provisioning() {
    let port, reader, reading, pending, timer, verifyTimer, verification, hideSecrets;
    return {
        supported: !!navigator.serial && window.isSecureContext,
        connected: false, busy: false, status: 'Disconnected', progress: 0,
        message: 'Pilih port USB yang tersambung ke ESP32-S3.', logs: [], networks: [],
        ssid: '', wifi: '', showWifi: false, showMqtt: false, secret: '', host: '', mqttPort: '',
        manualMqtt: false, username: '', manualPassword: '', authError: '',
        init() {
            hideSecrets = () => {
                this.manualPassword = this.secret = this.wifi = '';
                this.showMqtt = this.showWifi = false;
            };
            window.addEventListener('pagehide', hideSecrets);
            navigator.serial?.addEventListener('disconnect', this.unplug = event => {
                if (event.target === port) this.detached();
            });
            this.host = this.$root.dataset.host;
            this.username = this.$root.dataset.username;
            this.mqttPort = this.$root.dataset.port;
        },
        destroy() {
            window.removeEventListener('pagehide', hideSecrets);
            navigator.serial?.removeEventListener('disconnect', this.unplug);
            this.disconnect();
        },
        log(text) {
            this.logs = [...this.logs.slice(-79), new Date().toLocaleTimeString() + '  ' + text];
            this.$nextTick(() => {
                const pane = this.$refs.monitor;
                if (pane) pane.scrollTop = pane.scrollHeight;
            });
        },
        detached() {
            pending?.reject(new Error('USB terputus.'));
            this.connected = false;
            this.status = 'Disconnected';
            this.message = 'Koneksi USB ditutup.';

            this.manualPassword = this.secret = this.wifi = '';
            this.showWifi = this.showMqtt = false;
            port = null;
        },
        async close() {
            await reader?.cancel().catch(() => {});
            await reading;
            if (port?.readable || port?.writable) await port.close();
        },
        async disconnect() {
            clearTimeout(verifyTimer);
            verification = null;
            try { await this.close(); } finally { this.detached(); }
        },
        async open() {
            await port.open({ baudRate: 115200, bufferSize: 16384 });
            const serial = port;
            const stream = reader = serial.readable.getReader();
            const decoder = new TextDecoder();
            reading = (async () => {
                let buffer = '';
                try {
                    while (true) {
                        const { value, done } = await stream.read();
                        if (done) break;
                        buffer += decoder.decode(value, { stream: true });
                        const lines = buffer.split('\n');
                        buffer = lines.pop().slice(-16384);
                        for (const line of lines) this.receive(line.trim());
                    }
                } catch {
                    if (serial === port) this.detached();
                } finally {
                    stream.releaseLock();
                    if (reader === stream) reader = null;
                }
            })();
            this.connected = true;
            this.status = 'Connected';
        },
        receive(line) {
            if (!line) return;
            if (/^Gagal tersambung\. MQTT=-10, CONNACK=4$/.test(line)) {
                this.authError = 'EMQX menolak username atau kata sandi (CONNACK 4). Periksa akun perangkat pada broker ini. Jika akun sudah tersedia, pilih kredensial EMQX manual dan terapkan ulang.';
                if (!this.busy && this.status !== 'Flashing') {
                    verification = null;
                    clearTimeout(verifyTimer);
                    this.status = 'Failed';
                    this.message = 'Autentikasi MQTT gagal.';
                }
            }
            if (line.startsWith('MQTT siap.')) this.authError = '';
            if (pending && (line.startsWith(pending.prefix) || line === 'S3:ERROR')) {
                if (line === 'S3:ERROR') pending.reject(new Error('Konfigurasi ditolak oleh perangkat.'));
                else pending.resolve(line.slice(pending.prefix.length));
            }
            if (/^(Wi-Fi |MQTT |LCD |Hall |Koneksi |Mode lokal\.|Menghubungkan |Gagal tersambung|Perangkat |Tidak ada balasan|Waktu input|S3:(READY|SAVED|RESET_OK|ERROR|RESTARTING))/.test(line)
                && !/pass|secret|S3:SAVE |[{}]|\d{6}/i.test(line)) this.log(line.slice(0, 150));
        },
        async exchange(command, prefix, timeout = 15000) {
            if (!port?.writable) throw new Error('Hubungkan kembali board.');
            const writer = port.writable.getWriter();
            try {
                return await new Promise((resolve, reject) => {
                    pending = { prefix, resolve, reject };
                    timer = setTimeout(() => reject(new Error('Tidak ada balasan. Periksa firmware, port dan mode BOOT.')), timeout);
                    writer.write(encoder.encode('\nS3:' + command + '\n')).catch(reject);
                });
            } finally {
                clearTimeout(timer);
                pending = null;
                writer.releaseLock();
            }
        },
        async hello() {
            for (let i = 0; i < 4; i++) {
                try { return await this.exchange('HELLO', 'S3:READY 2', 4500); }
                catch (error) { if (!port || i === 3) throw error; }
            }
        },
        async run(action) {
            if (this.busy) return;
            this.busy = true;
            try {
                if (action === 'connect') {
                    port = await navigator.serial.requestPort();
                    await this.open();
                    this.message = 'Port siap. Unggah firmware jika board belum mendukung provisioning USB.';
                } else if (action === 'disconnect') {
                    await this.disconnect();
                } else if (action === 'flash') {
                    if (!confirm('Timpa firmware ESP32-S3? Pastikan pintu tidak digunakan dan jangan cabut USB.')) return;
                    verification = null;
                    await this.flash();
                } else {
                    if (action === 'reset' && !confirm('Hapus konfigurasi Wi-Fi dan MQTT di board? Pemasangan di website tetap ada.')) return;
                    if (action === 'save' && !confirm('Terapkan konfigurasi dan mulai ulang ESP32-S3?')) return;
                    verification = null;
                    this.status = 'Configuring';
                    this.message = 'Menunggu firmware ESP32-S3…';
                    await this.hello();
                    if (action === 'scan') {
                        this.message = 'Memindai Wi-Fi 2,4 GHz…';
                        const list = JSON.parse(await this.exchange('SCAN', 'S3:WIFI '));
                        if (!Array.isArray(list)) throw new Error('Pemindaian gagal. Coba kembali atau isi SSID manual.');
                        this.networks = list.filter((n, i) => n.ssid && list.findIndex(x => x.ssid === n.ssid) === i);
                        this.message = this.networks.length + ' jaringan ditemukan.';
                    } else if (action === 'save') {
                        await this.apply();
                        return;
                    } else {
                        const reset = action === 'reset';
                        await this.exchange(reset ? 'RESET' : 'RESTART', reset ? 'S3:RESET_OK' : 'S3:RESTARTING');
                        if (reset) {
                            this.authError = this.ssid = this.manualPassword = this.secret = this.wifi = '';
                            this.showWifi = this.showMqtt = false;
                        }
                        this.message = reset ? 'Pengaturan dihapus. Konfigurasikan kembali melalui USB.' : 'Perangkat memulai ulang.';
                    }
                    this.status = 'Connected';
                }
            } catch (error) {
                this.status = error.name === 'NotFoundError' ? 'Disconnected' : 'Failed';
                this.message = error.name === 'NotFoundError' ? 'Pemilihan port dibatalkan.' : error.message;
                if (!port?.readable) this.connected = false;
            } finally {
                this.busy = false;
            }
        },
        async settings() {
            const data = await (await request(this.$root.dataset.settings, { method: 'POST' })).json();
            if (String(data.revision) !== this.$root.dataset.revision || String(data.room_id) !== this.$root.dataset.room) {
                throw new Error('Pasangan ruangan berubah. Muat ulang halaman.');
            }
            return data;
        },
        async reveal() {
            if (this.manualMqtt) {
                this.showMqtt = !this.showMqtt;
                return;
            }
            if (this.showMqtt) {
                this.showMqtt = false;
                this.secret = '';
                return;
            }
            try {
                const credentials = await this.settings();
                this.secret = credentials.mqtt_password;
                this.showMqtt = true;
            } catch (error) { this.status = 'Failed'; this.message = error.message; }
        },
        async apply() {
            const data = await this.settings();
            if (data.host !== this.host || Number(data.port) !== Number(this.mqttPort)) throw new Error('Broker berubah. Muat ulang halaman.');
            if (this.manualMqtt) {
                if (!this.username.trim() || !this.manualPassword || encoder.encode(this.username).length > 79 ||
                    encoder.encode(this.manualPassword).length > 256 || /[\x00-\x1f]/.test(this.username + this.manualPassword)) {
                    throw new Error('Isi username EMQX (maksimal 79 byte) dan kata sandi perangkat (maksimal 256 byte).');
                }
                data.username = this.username;
                data.mqtt_password = this.manualPassword;
            }
            const length = encoder.encode(this.wifi).length;
            if (!this.ssid || encoder.encode(this.ssid).length > 32 || (length && length < 8) || length > 63) throw new Error('SSID maksimal 32 byte. Kata sandi 8–63 byte atau kosong untuk jaringan terbuka.');
            const id = hex(crypto.getRandomValues(new Uint8Array(16)));
            const body = JSON.stringify({ ...data, provisioning: id, ssid: this.ssid, wifi_password: this.wifi });
            if (encoder.encode(body).length > 3060) throw new Error('Konfigurasi terlalu panjang.');
            await this.exchange('SAVE ' + body, 'S3:SAVED');
            this.authError = this.manualPassword = this.wifi = this.secret = '';

            this.showMqtt = this.showWifi = false;
            this.message = 'Tersimpan di NVS. Menunggu verifikasi MQTT dari board…';
            const deadline = Date.now() + 100000;
            verification = id;
            const verify = async () => {
                if (verification !== id) return;
                try {
                    const response = await request(this.$root.dataset.status, { headers: { 'X-Provisioning-Id': id } });
                    const { online } = await response.json();
                    if (verification !== id) return;
                    if (online) {
                        this.status = 'Online';
                        this.message = 'Heartbeat MQTT diterima untuk perangkat dan ruangan yang dipilih.';
                        return;
                    }
                } catch { /* Retry temporary connection failures until the deadline. */ }
                if (verification !== id) return;
                if (Date.now() >= deadline) {
                    this.status = 'Failed';
                    this.message = 'Belum ada heartbeat baru. Periksa Wi-Fi, TLS, ACL EMQX dan subscriber. Terapkan ulang tanpa flashing.';
                } else verifyTimer = setTimeout(verify, 4000);
            };
            verifyTimer = setTimeout(verify, 4000);
        },
        async flash() {
            this.status = 'Flashing';
            this.progress = 0;
            this.message = 'Memeriksa berkas dan chip…';
            const { Transport, ESPLoader } = await import('@espressif/esptool-js');
            const images = await firmware(this.$root.dataset.firmware);
            await this.close();
            const transport = new Transport(port, false);
            const loader = new ESPLoader({ transport, baudrate: 460800, romBaudrate: 115200, debugLogging: false });
            try {
                await loader.main();
                const size = await loader.detectFlashSize();
                this.log(loader.chip.CHIP_NAME + ' · ' + (size || 'ukuran tidak diketahui'));
                if (loader.chip.CHIP_NAME !== 'ESP32-S3' || size !== '16MB') throw new Error('Hanya ESP32-S3 dengan flash 16 MB yang didukung.');
                this.message = 'Menulis firmware. Jangan cabut USB.';
                const total = images.reduce((sum, image) => sum + image.data.length, 0);
                await loader.writeFlash({
                    fileArray: images, flashSize: '16MB', flashMode: 'keep', flashFreq: 'keep',
                    eraseAll: false, compress: true,
                    reportProgress: (index, written, length) => {
                        const previous = images.slice(0, index).reduce((sum, item) => sum + item.data.length, 0);
                        this.progress = Math.min(99, Math.floor(100 * (previous + images[index].data.length * written / length) / total));
                    },
                });
                this.progress = 100;
                await loader.after();
            } finally {
                await transport.disconnect();
                this.connected = false;
            }
            await sleep(1200);
            await this.open();
            this.message = 'Firmware terpasang. Pindai Wi-Fi lalu terapkan konfigurasi.';
        },
    };
}
