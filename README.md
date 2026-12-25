<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## Reservasi Ruangan

### Prasyarat

- PHP 8.3 atau lebih baru
- Composer
- Node.js dan npm
- SQLite untuk pengembangan lokal

### Instalasi lokal

```powershell
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
npm install
npm run build
php artisan serve
```

Akun demo:

- Admin: `admin@example.test` / `password`
- Pengelola: `pengelola@example.test` / `password`
- Penyewa: `penyewa@example.test` / `password`

Masuk melalui `/masuk`. Admin langsung diarahkan ke Dasbor Admin di `/dashboard`.

### Fitur Admin

- **Dasbor**: angka yang dapat diklik, jadwal ruang (garis waktu atau daftar), antrean "Perlu Ditangani", tren reservasi, dan aktivitas terbaru. Data diperbarui otomatis setiap 30 detik selama tab terlihat.
- **Reservasi**: daftar berfilter dan pembuatan reservasi untuk Penyewa dalam tiga langkah.
- **Pengguna** dan **Cakupan Pengelola**: akun Pengelola/Penyewa (tautan atur kata sandi lewat surel) serta penugasan ruangan dan kategori.
- **Laporan Masuk**, **Notifikasi**, dan **Log Aktivitas**.
- **Perangkat IoT** dan **Pengaturan EMQX**: pasangan ruangan, rotasi kredensial, uji koneksi.

### Memperbarui instalasi yang sudah ada

```powershell
composer install
php artisan migrate
npm install
npm run build
```

Migrasi hanya menambah tabel dan indeks, sehingga data lama tetap ada.

### Data demo dan simulasi MQTT

```powershell
php artisan db:seed --class=DemoDashboardSeeder
```

Seeder demo hanya berjalan di lingkungan lokal atau pengujian, dan menambahkan ruangan, reservasi, perangkat, serta laporan contoh ke database yang aktif. Untuk mencoba tanpa broker, atur `EMQX_TRANSPORT=fake`; antarmuka akan menampilkan label "Simulasi".

Opsi lain: `EMQX_ALLOWED_PORTS` (bawaan `8883,1883`) dan `EMQX_ALLOWED_HOSTS` untuk membatasi alamat broker. Dengan `MAIL_MAILER=log`, tautan atur kata sandi ditulis ke `storage/logs`; gunakan SMTP di produksi.

### Laravel Boost

Laravel Boost sudah terpasang sebagai dependensi pengembangan. Konfigurasi VS Code tersedia di [.vscode/mcp.json](.vscode/mcp.json). Server dapat dijalankan oleh VS Code melalui:

```text
Ctrl+Shift+P -> MCP: List Servers -> laravel-boost -> Start Server
```

Command Boost tetap dapat dijalankan secara lokal dengan `php artisan boost:mcp`.

### Pekerja dan penjadwal

Jalankan masing-masing proses pada terminal terpisah:

```powershell
php artisan queue:work
php artisan mqtt:subscribe
php artisan schedule:work
npm run dev
```

Konfigurasi EMQX disimpan melalui halaman Admin dan hanya tersimpan jika uji koneksi berhasil; subscriber yang berjalan akan menyambung ulang sendiri. Status perangkat hanya diperbarui selama `mqtt:subscribe` berjalan, dan `schedule:work` menandai perangkat terputus setelah 90 detik tanpa heartbeat. Gunakan port TLS 8883 untuk EMQX Cloud Serverless pada konfigurasi aman, dan jangan menyimpan kredensial sungguhan di sumber.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
