<?php

use App\Models\Device;
use App\Services\DeviceTelemetry;
use App\Services\ReservationSchedulePublisher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    Device::markStaleOffline();
})->everyMinute();

Schedule::call(function (DeviceTelemetry $telemetry): void {
    $telemetry->checkOverdueOpenDoors();
})->name('check-overdue-open-doors')->everyFiveSeconds()->withoutOverlapping(1);

Schedule::call(function (DeviceTelemetry $telemetry): void {
    $telemetry->expireManualCommands();
})->name('expire-manual-door-commands')->everyFiveSeconds()->withoutOverlapping(1);

Schedule::call(function (ReservationSchedulePublisher $publisher): void {
    $publisher->publishOnline();
})->name('publish-reservation-schedules')->everyFifteenSeconds()->withoutOverlapping(1);
