<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BrokerController;
use App\Http\Controllers\Admin\DashboardDataController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReservationController as AdminReservationController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\ScopeController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DeviceProvisioningController;
use App\Http\Controllers\DoorStatusController;
use App\Http\Controllers\Manager\CategoryController as ManagerCategoryController;
use App\Http\Controllers\Manager\DashboardDataController as ManagerDashboardDataController;
use App\Http\Controllers\Manager\DoorController as ManagerDoorController;
use App\Http\Controllers\Manager\GrantController as ManagerGrantController;
use App\Http\Controllers\Manager\LogController as ManagerLogController;
use App\Http\Controllers\Manager\ReportController as ManagerReportController;
use App\Http\Controllers\Manager\ReservationController as ManagerReservationController;
use App\Http\Controllers\Manager\RoomController as ManagerRoomController;
use App\Http\Controllers\Manager\ScheduleController as ManagerScheduleController;
use App\Http\Controllers\Manager\SearchController as ManagerSearchController;
use App\Http\Controllers\ManualDoorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\Tenant\AccessController as TenantAccessController;
use App\Http\Controllers\Tenant\DashboardDataController as TenantDashboardDataController;
use App\Http\Controllers\Tenant\ReportController as TenantReportController;
use App\Http\Controllers\Tenant\ScheduleController as TenantScheduleController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/masuk', [LoginController::class, 'create'])->name('login');
    Route::post('/masuk', [LoginController::class, 'store']);
    Route::get('/atur-kata-sandi/{token}', [PasswordResetController::class, 'create'])->name('password.reset');
    Route::post('/atur-kata-sandi', [PasswordResetController::class, 'store'])->middleware('throttle:6,1')->name('password.update');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/keluar', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profil/kata-sandi', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('profile.password');

    Route::controller(NotificationController::class)->prefix('notifikasi')->name('notifications.')->group(function (): void {
        Route::get('/', 'index')->name('index');
        Route::post('/baca-semua', 'readAll')->name('read-all');
        Route::post('/{notification}/baca', 'read')->name('read');
    });

    Route::get('/ruangan', [RoomController::class, 'index'])->name('rooms.index');
    Route::get('/ruangan/{room}/ketersediaan', [RoomController::class, 'availability'])->name('rooms.availability');
    Route::get('/ruangan/{room}/status-pintu', [DoorStatusController::class, 'room'])->name('rooms.door-status');
    Route::get('/status-pintu/dasbor', [DoorStatusController::class, 'dashboard'])->name('door-status.dashboard');

    Route::middleware(['role:Admin,Pengelola', 'can:controlLock,room'])->group(function (): void {
        Route::get('/ruangan/{room}/kontrol-pintu', [ManualDoorController::class, 'status'])->name('doors.control.status');
        Route::post('/ruangan/{room}/kontrol-pintu', [ManualDoorController::class, 'store'])->middleware('throttle:12,1')->name('doors.control.store');
    });

    Route::get('/reservasi', [ReservationController::class, 'index'])->name('reservations.index');
    Route::get('/ruangan/{room}/reservasi/buat', [ReservationController::class, 'create'])->name('reservations.create');
    Route::post('/ruangan/{room}/reservasi', [ReservationController::class, 'store'])->name('reservations.store');
    Route::get('/reservasi/{reservation}', [ReservationController::class, 'show'])->name('reservations.show');
    Route::post('/reservasi/{reservation}/batal', [ReservationController::class, 'cancel'])->name('reservations.cancel');
    Route::post('/reservasi/{reservation}/akhiri', [ReservationController::class, 'finish'])->name('reservations.finish');

    Route::middleware('role:Penyewa')->group(function (): void {
        Route::get('/dasbor-penyewa/data', TenantDashboardDataController::class)->name('tenant.dashboard.data');
        Route::get('/jadwal-penyewa/fragmen', [TenantScheduleController::class, 'fragment'])->name('tenant.schedule.fragment');

        Route::controller(TenantAccessController::class)->prefix('kode-akses')->name('tenant.access.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{grant}/kode', 'code')->middleware('throttle:60,1,access-code-')->name('code');
            Route::post('/ruang/{room}/sementara', 'requestTemporary')->middleware('throttle:temporary-access')->name('temporary');
        });

        Route::controller(TenantReportController::class)->prefix('laporan-saya')->name('tenant.reports.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/buat', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{report}', 'show')->name('show');
            Route::post('/{report}/balas', 'reply')->name('reply');
        });
    });

    Route::middleware('role:Pengelola')->prefix('pengelola')->name('manager.')->group(function (): void {
        Route::get('/dasbor/data', ManagerDashboardDataController::class)->name('dashboard.data');
        Route::get('/cari', ManagerSearchController::class)->middleware('throttle:120,1')->name('search');

        Route::get('/jadwal', [ManagerScheduleController::class, 'index'])->name('schedule.index');
        Route::get('/jadwal/fragmen', [ManagerScheduleController::class, 'fragment'])->name('schedule.fragment');

        Route::controller(ManagerRoomController::class)->prefix('ruang')->name('rooms.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{room}/ubah', 'edit')->name('edit');
            Route::put('/{room}', 'update')->name('update');
            Route::delete('/{room}', 'destroy')->name('destroy');
            Route::post('/{room}/arsipkan', 'archive')->name('archive');
            Route::get('/{room}/jadwal', 'schedule')->name('schedule');
            Route::put('/{room}/jadwal/jam', 'updateHours')->name('hours.update');
            Route::post('/{room}/jadwal/pengecualian', 'storeException')->name('exceptions.store');
            Route::delete('/{room}/jadwal/pengecualian/{exception}', 'deleteException')->name('exceptions.destroy');
        });

        Route::controller(ManagerCategoryController::class)->prefix('kategori')->name('categories.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{category}/ubah', 'edit')->name('edit');
            Route::put('/{category}', 'update')->name('update');
            Route::post('/{category}/arsipkan', 'archive')->name('archive');
        });

        Route::controller(ManagerReservationController::class)->prefix('reservasi')->name('reservations.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{reservation}', 'show')->name('show');
            Route::get('/{reservation}/panel', 'panel')->name('panel');
            Route::post('/{reservation}/batal', 'cancel')->name('cancel');
        });

        Route::controller(ManagerGrantController::class)->prefix('hak-akses')->name('grants.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{tenant}', 'edit')->name('edit');
            Route::post('/{tenant}/tinjau', 'review')->name('review');
            Route::put('/{tenant}', 'update')->name('update');
        });

        Route::controller(ManagerDoorController::class)->prefix('pintu')->name('doors.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/{room}/buka', 'unlock')->middleware('throttle:12,1')->name('unlock');
        });

        Route::get('/log', [ManagerLogController::class, 'index'])->name('logs.index');

        Route::controller(ManagerReportController::class)->prefix('laporan')->name('reports.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{report}', 'show')->name('show');
            Route::post('/{report}/balas', 'reply')->name('reply');
            Route::post('/{report}/status', 'updateStatus')->name('status');
        });
    });

    Route::middleware('role:Admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/dasbor/data', DashboardDataController::class)->name('dashboard.data');
        Route::get('/cari', SearchController::class)->middleware('throttle:120,1')->name('search');

        Route::get('/jadwal', [ScheduleController::class, 'index'])->name('schedule.index');
        Route::get('/jadwal/fragmen', [ScheduleController::class, 'fragment'])->name('schedule.fragment');

        Route::controller(AdminReservationController::class)->prefix('reservasi')->name('reservations.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/buat', 'create')->name('create');
            Route::get('/buat/jadwal', 'slot')->name('slot');
            Route::get('/buat/konfirmasi', 'confirm')->name('confirm');
            Route::post('/', 'store')->name('store');
            Route::get('/{reservation}', 'show')->name('show');
            Route::get('/{reservation}/panel', 'panel')->name('panel');
        });

        Route::controller(AccountController::class)->prefix('pengguna')->name('users.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/tambah', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{user}/ubah', 'edit')->name('edit');
            Route::put('/{user}', 'update')->name('update');
            Route::get('/{user}/nonaktifkan', 'deactivation')->name('deactivation');
            Route::post('/{user}/nonaktifkan', 'deactivate')->name('deactivate');
            Route::post('/{user}/aktifkan', 'activate')->name('activate');
            Route::post('/{user}/tautan-kata-sandi', 'passwordLink')->name('password-link');
        });

        Route::controller(ScopeController::class)->prefix('cakupan')->name('scopes.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{manager}', 'edit')->name('edit');
            Route::post('/{manager}/tinjau', 'review')->name('review');
            Route::put('/{manager}', 'update')->name('update');
        });

        Route::controller(ReportController::class)->prefix('laporan')->name('reports.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/{report}', 'show')->name('show');
            Route::post('/{report}/balas', 'reply')->name('reply');
            Route::post('/{report}/status', 'updateStatus')->name('status');
        });

        Route::controller(DeviceController::class)->prefix('perangkat')->name('devices.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('/status', 'status')->name('status');
            Route::post('/', 'store')->name('store');
            Route::get('/{device}', 'show')->name('show');
            Route::delete('/{device}', 'destroy')->name('destroy');
            Route::get('/{device}/status-pintu', [DoorStatusController::class, 'device'])->name('door-status');
            Route::post('/{device}/pasangkan', 'pair')->name('pair');
            Route::post('/{device}/lepas', 'unpair')->name('unpair');
            Route::post('/{device}/nonaktifkan', 'deactivate')->name('deactivate');
            Route::post('/{device}/aktifkan', 'activate')->name('activate');
            Route::post('/{device}/kredensial', 'rotateCredential')->name('credential');
            Route::post('/{device}/kredensial/buat', [DeviceProvisioningController::class, 'generate'])->name('credential.generate');
            Route::post('/{device}/kredensial/csv', [DeviceProvisioningController::class, 'download'])->name('credential.csv');
            Route::get('/{device}/firmware', [DeviceProvisioningController::class, 'firmware'])->name('firmware');
            Route::post('/{device}/provisioning', [DeviceProvisioningController::class, 'settings'])->middleware('throttle:12,1,provision-')->name('provision');
            Route::get('/{device}/provisioning', [DeviceProvisioningController::class, 'status'])->name('provision-status');
        });

        Route::controller(BrokerController::class)->prefix('emqx')->name('emqx.')->group(function (): void {
            Route::get('/', 'show')->name('show');
            Route::post('/config', 'save')->middleware('throttle:10,1')->name('save');
            Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
        });

        Route::get('/aktivitas', [ActivityLogController::class, 'index'])->name('activity.index');

        Route::controller(NotificationController::class)->prefix('notifikasi')->name('notifications.')->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::post('/baca-semua', 'readAll')->name('read-all');
            Route::post('/{notification}/baca', 'read')->name('read');
        });
    });
});
