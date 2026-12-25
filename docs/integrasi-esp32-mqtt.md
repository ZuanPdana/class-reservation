# Integrasi ESP32 dan MQTT EMQX

Dokumen ini menjadi spesifikasi masa depan untuk ESP32. Implementasi firmware, kode GPIO, wiring, Sketch dan PlatformIO sengaja tidak disertakan pada tahap ini.

## Identitas perangkat

- Prefix: `rooms/v1/devices/{device_id}`
- `device_id`: huruf, angka, `_` atau `-`, maksimal 64 karakter.
- Setiap perangkat memiliki MQTT client ID dan kredensial broker terpisah.
- Satu perangkat aktif hanya boleh dipasangkan dengan satu ruangan; satu ruangan aktif hanya boleh memiliki satu perangkat.

## Kontrak MQTT

Waktu dalam pesan JSON menggunakan UTC ISO 8601, kecuali `schedule` yang menggunakan Unix milidetik UTC. QoS 1 untuk semua komunikasi akses dan peristiwa kritis. Pesan keypad, hasil, perintah, ACK, dan jadwal tidak dipertahankan (`retain=false`).

| Suffix | Publisher | Contoh atribut |
| --- | --- | --- |
| `access/request` | Perangkat | `request_id`, `type` (`enter` atau `code`), `digits` untuk kode |
| `access/result` | Laravel | `request_id`, `decision`, `reason` aman untuk keypad |
| `command` | Laravel | `command_id`, `action`, `pairing_revision`, `issued_at`, `expires_at` |
| `ack` | Perangkat | `command_id`, `accepted`, `executed`, `rejected` atau `failed` |
| `event` | Perangkat | `event_id`, `sensor_change`, `event_type`, `observed_at` |
| `presence` | Perangkat atau Last Will | `state`, `heartbeat_at`, `client_id` |
| `schedule` | Laravel | `pairing_revision`, `end_ms`, `previous_ms`, `issued_ms` |

`end_ms` adalah waktu akhir reservasi aktif; `previous_ms` adalah waktu akhir reservasi yang berakhir dalam 10 detik terakhir. Keduanya bernilai `0` jika tidak ada reservasi yang sesuai. Reservasi dibatalkan tidak disertakan. Jadwal dikirim setelah perubahan reservasi tersimpan dan disegarkan setiap 15 detik untuk perangkat terhubung. Jalankan scheduler Laravel secara terus-menerus agar penyegaran berjalan.

Firmware bertanggung jawab membunyikan buzzer selama 10 detik saat reservasi berakhir, serta bergantian 1 detik hidup dan 1 detik mati setelah pintu terus terbuka selama 10 menit sampai tertutup. Paket firmware dan `laravel/alarm.patch` tidak disertakan dalam repositori ini; kesesuaian firmware harus diverifikasi sebelum penerapan.

Contoh permintaan Enter:

```json
{"request_id":"req-001","type":"enter","device_time":"2026-01-12T02:59:00Z"}
```

Contoh permintaan kode:

```json
{"request_id":"req-002","type":"code","digits":"123456","device_time":"2026-01-12T03:00:00Z"}
```

Jangan pernah memasukkan payload mentah keypad atau rahasia TOTP ke log, trace, job atau dokumen.

## Yang diproses subscriber Laravel

- `presence`: `state` bernilai `online` atau `offline`, dan `heartbeat_at` (UTC). Heartbeat lama pada pesan retained tidak dianggap baru.
- `event`: `event_type` bernilai `sensor_change`, `event_id` unik, `sensor_change` bernilai `open` atau `closed`, dan `observed_at` (UTC). ID duplikat serta pembacaan dengan waktu yang lebih lama atau sama diabaikan.
- Perangkat dianggap terhubung jika heartbeat terakhir tidak lebih dari 90 detik, sehingga kirim heartbeat lebih sering dari itu.

## Aturan akses

- Enter mode: `Enter` tanpa kode hanya sah selama slot aktif.
- Code mode: hanya kode TOTP pemilik reservasi yang sah.
- Di luar jadwal aktif: hanya grant sementara yang sah dan dikeluarkan melalui web.
- Laravel adalah otoritas keputusan. Perangkat hanya mengeksekusi perintah yang valid dan belum kedaluwarsa.
- Perintah memiliki TTL maksimum 5 detik dan harus ditolak jika pasangan, versi, waktu atau target tidak sesuai.
- Admin dapat mengendalikan semua ruangan; Pengelola hanya ruangan yang ditugaskan. Perintah manual memerlukan alasan, konfirmasi, perangkat terhubung, dan jeda 5 detik antarperintah. Publikasi bukan bukti eksekusi; hanya ACK `executed` mengonfirmasi eksekusi, bukan posisi fisik bolt.
- Perintah `lock` dinonaktifkan secara default karena firmware tidak tersedia di repositori. Setelah firmware setiap perangkat diuji, daftarkan ID yang didukung saja dalam `DOOR_LOCK_SUPPORTED_DEVICE_IDS=ESP-A,ESP-B`, lalu perbarui cache konfigurasi jika digunakan. Backend menolak `lock` kecuali sensor Hall terbaru menunjukkan pintu tertutup.
- Firmware yang mendukung `lock` harus berlangganan topic `command` QoS 1, memvalidasi identitas, revisi pasangan dan masa berlaku, menolak ID perintah duplikat, memeriksa sensor pintu secara lokal sebelum mengunci, dan mengirim ACK `executed` hanya setelah eksekusi atau `rejected`/`failed` bila gagal. Pelepasan darurat mekanis harus tetap berfungsi tanpa jaringan atau daya.
- Tanpa sensor bolt, status fisik kunci selalu tidak diketahui; ACK dan status daun pintu tidak membuktikan posisi bolt.

## MQTTX dua perangkat

Gunakan identitas dummy terpisah untuk dua perangkat.

1. Langganan perangkat A ke `rooms/v1/devices/ESP-A/access/request`.
2. Langganan perangkat B ke `rooms/v1/devices/ESP-B/access/request`.
3. Pastikan kredensial A tidak dapat berlangganan topic perangkat B.
4. Kirim permintaan Enter dengan `req-A-001` melalui MQTTX sebagai perangkat A.
5. Verifikasi Laravel memberikan `request_id` yang sama pada topic result A.
6. Jangan mengirim perintah unlock manual tanpa alasan, pasangan aktif dan konfirmasi Admin/Pengelola.

## Konfigurasi EMQX

- Gunakan host deployment EMQX Cloud, bukan URL dashboard.
- Gunakan port TLS yang ditunjukkan console, umumnya 8883.
- Aktifkan verifikasi sertifikat dan hostname.
- Gunakan kredensial terpisah untuk backend, perangkat dan Management API.
- Terapkan deny-by-default dan ACL exact topic.
- Subscriber memakai `EMQX_BACKEND_CLIENT_ID`; koneksi penerbit mandiri menggunakan ID tersebut sebagai awalan dengan sufiks acak agar tidak memutus subscriber. Jika ACL atau autentikasi dibatasi berdasarkan client ID, izinkan awalan penerbit tersebut untuk kredensial backend yang sama.

## Keadaan pintu

- Hall sensor hanya dapat melaporkan posisi daun pintu. Status konektivitas perangkat dan kondisi fisik pintu ditampilkan terpisah.
- Dasbor, detail ruangan, pemantauan Pengelola, dan pengelolaan perangkat memperbarui status tanpa reload setiap 5 detik. Pembacaan sensor lebih dari 300 detik ditampilkan sebagai tidak diketahui.
- Insiden pintu terbuka diperiksa setiap 5 detik setelah masa tenggang ruangan berakhir, hanya dari pembacaan Hall yang masih segar. Pembacaan `closed` yang baru menyelesaikan insiden secara otomatis.
- Sensor kunci terpisah diperlukan untuk mengonfirmasi posisi bolt.
- Tombol keluar di dalam ruangan harus memiliki pelepasan mekanis mandiri dari MQTT dan harus tetap berfungsi saat jaringan atau Laravel mati.
- Tombol, buzzer dan solenoid akan dirancang pada tahap firmware terpisah.
