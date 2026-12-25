<?php

use App\Contracts\MqttTransport;
use App\Models\Device;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomPairing;
use App\Models\User;
use App\Services\AccountLifecycle;
use App\Services\FakeMqttTransport;
use App\Services\PhpMqttTransport;
use App\Services\ReservationSchedulePublisher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\PublishedMessage;
use PhpMqtt\Client\Repositories\MemoryRepository;

uses(RefreshDatabase::class);

function pairScheduleDevice(Room $room, Device $device, int $revision = 1): void
{
    RoomPairing::create([
        'room_id' => $room->id, 'device_id' => $device->id,
        'pairing_revision' => $revision, 'paired_at' => now('UTC')->subDay(),
    ]);
}

it('publishes the current and most recent non-cancelled end in UTC milliseconds', function () {
    $now = CarbonImmutable::parse('2026-12-25 09:00:00', 'UTC');
    $this->travelTo($now);
    $room = Room::factory()->create();
    $active = Reservation::factory()->between($now->subMinutes(20), $now->addMinutes(30))->create(['room_id' => $room->id]);
    $previous = Reservation::factory()->between($now->subHour(), $now->subSeconds(9))->create(['room_id' => $room->id, 'status' => 'completed']);
    Reservation::factory()->cancelled()->between($now->subHour(), $now->subSeconds(2))->create(['room_id' => $room->id]);
    Reservation::factory()->between($now->subHour(), $now->subSeconds(11))->create(['room_id' => $room->id]);
    $device = Device::factory()->online()->create(['device_id' => 'ESP-SCHED']);
    pairScheduleDevice($room, $device, 7);
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);

    app(ReservationSchedulePublisher::class)->publishOnline();

    expect($transport->published)->toHaveCount(1)
        ->and($transport->published[0])->toBe([
            'topic' => 'rooms/v1/devices/ESP-SCHED/schedule',
            'payload' => [
                'pairing_revision' => 7,
                'end_ms' => $active->ends_at->getTimestampMs(),
                'previous_ms' => $previous->ends_at->getTimestampMs(),
                'issued_ms' => $now->getTimestampMs(),
            ],
        ]);
});

it('refreshes only online paired devices and uses zero for missing or expired reservations', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', 'UTC'));
    $room = Room::factory()->create();
    Reservation::factory()->between(now('UTC')->subHour(), now('UTC')->subSeconds(11))->create(['room_id' => $room->id]);
    $device = Device::factory()->online()->create();
    pairScheduleDevice($room, $device);
    pairScheduleDevice(Room::factory()->create(), Device::factory()->offline()->create());
    pairScheduleDevice(Room::factory()->create(), Device::factory()->stale()->create());
    Device::factory()->online()->create();
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);

    app(ReservationSchedulePublisher::class)->publishOnline();

    expect($transport->published)->toHaveCount(1)
        ->and($transport->published[0]['payload']['end_ms'])->toBe(0)
        ->and($transport->published[0]['payload']['previous_ms'])->toBe(0);
});

it('publishes after committed changes and cancellation, but not after rollback', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', 'UTC'));
    $room = Room::factory()->create();
    $device = Device::factory()->online()->create();
    pairScheduleDevice($room, $device);
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);

    $reservation = DB::transaction(fn () => Reservation::factory()
        ->between(now('UTC')->subMinute(), now('UTC')->addHour())->create(['room_id' => $room->id]));
    expect($transport->published)->toHaveCount(1)
        ->and($transport->published[0]['payload']['end_ms'])->toBe($reservation->ends_at->getTimestampMs());

    DB::transaction(fn () => $reservation->update(['status' => 'cancelled']));
    expect($transport->published)->toHaveCount(2)
        ->and($transport->published[1]['payload']['end_ms'])->toBe(0)
        ->and($transport->published[1]['payload']['previous_ms'])->toBe(0);

    try {
        DB::transaction(function () use ($room): void {
            Reservation::factory()->create(['room_id' => $room->id]);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
        // The schedule must not be sent for a rolled-back booking.
    }

    expect($transport->published)->toHaveCount(2);
});

it('publishes an updated schedule when a manager cancels an active reservation', function () {
    $now = CarbonImmutable::parse('2026-12-25 09:00:00', 'UTC');
    $this->travelTo($now);
    $room = Room::factory()->create();
    $manager = User::factory()->create(['role' => 'Pengelola', 'is_active' => true]);
    $room->managers()->attach($manager);
    $reservation = Reservation::factory()->between($now->subMinutes(5), $now->addMinutes(30))->create(['room_id' => $room->id]);
    pairScheduleDevice($room, Device::factory()->online()->create());
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);

    $this->actingAs($manager)->post(route('manager.reservations.cancel', $reservation), ['alasan' => 'Pembatalan'])
        ->assertSessionHas('sukses');

    expect($transport->published)->toHaveCount(1)
        ->and($transport->published[0]['payload']['end_ms'])->toBe(0)
        ->and($transport->published[0]['payload']['previous_ms'])->toBe(0);
});

it('publishes affected rooms when account deactivation cancels reservations in bulk', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 09:00:00', 'UTC'));
    $room = Room::factory()->create();
    $tenant = User::factory()->create(['role' => 'Penyewa']);
    Reservation::factory()->between(now('UTC')->addHour(), now('UTC')->addHours(2))->create(['room_id' => $room->id, 'owner_id' => $tenant->id]);
    pairScheduleDevice($room, Device::factory()->online()->create());
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);

    app(AccountLifecycle::class)->deactivate(adminUser(), $tenant);

    expect($transport->published)->toHaveCount(1)
        ->and($transport->published[0]['payload']['end_ms'])->toBe(0);
});

it('refreshes both rooms when a reservation moves and includes the exact ten-second boundary', function () {
    $now = CarbonImmutable::parse('2026-12-25 09:00:00', 'UTC');
    $this->travelTo($now);
    [$oldRoom, $newRoom] = Room::factory()->count(2)->create();
    $reservation = Reservation::factory()->between($now->subHour(), $now->subSeconds(10))->create(['room_id' => $oldRoom->id]);
    pairScheduleDevice($oldRoom, Device::factory()->online()->create(['device_id' => 'OLD']));
    pairScheduleDevice($newRoom, Device::factory()->online()->create(['device_id' => 'NEW']));
    $transport = new FakeMqttTransport;
    $this->app->instance(MqttTransport::class, $transport);

    $reservation->update(['room_id' => $newRoom->id]);

    expect($transport->published)->toHaveCount(2)
        ->and($transport->published[0]['topic'])->toBe('rooms/v1/devices/OLD/schedule')
        ->and($transport->published[0]['payload']['previous_ms'])->toBe(0)
        ->and($transport->published[1]['topic'])->toBe('rooms/v1/devices/NEW/schedule')
        ->and($transport->published[1]['payload']['previous_ms'])->toBe($reservation->ends_at->getTimestampMs());
});

it('logs a failed device publication and continues refreshing other devices', function () {
    $first = Room::factory()->create();
    $second = Room::factory()->create();
    pairScheduleDevice($first, Device::factory()->online()->create(['device_id' => 'BAD']));
    pairScheduleDevice($second, Device::factory()->online()->create(['device_id' => 'GOOD']));
    $transport = new class extends FakeMqttTransport
    {
        public function publish(string $topic, array $payload): void
        {
            if ($topic === 'rooms/v1/devices/BAD/schedule') {
                throw new RuntimeException('broker details must not be logged');
            }
            parent::publish($topic, $payload);
        }
    };
    $this->app->instance(MqttTransport::class, $transport);
    Log::shouldReceive('warning')->once()->withArgs(
        fn (string $message, array $context): bool => $context['room_id'] === $first->id && $context['error'] === RuntimeException::class,
    );

    app(ReservationSchedulePublisher::class)->publishOnline();

    expect($transport->published)->toHaveCount(1)
        ->and($transport->published[0]['topic'])->toBe('rooms/v1/devices/GOOD/schedule');
});

it('publishes QoS one without retention and reports missing broker acknowledgments', function () {
    $client = Mockery::mock(MqttClient::class);
    $repository = new MemoryRepository;
    $transport = new PhpMqttTransport;
    (new ReflectionProperty(PhpMqttTransport::class, 'client'))->setValue($transport, $client);
    (new ReflectionProperty(PhpMqttTransport::class, 'publisherRepository'))->setValue($transport, $repository);
    $topic = 'rooms/v1/devices/ESP/schedule';
    $payload = ['pairing_revision' => 1, 'end_ms' => 0, 'previous_ms' => 0, 'issued_ms' => 1];
    $client->shouldReceive('publish')->once()->with($topic, json_encode($payload), 1, false)
        ->andReturnUsing(function () use ($repository, $topic, $payload): void {
            $repository->addPendingOutgoingMessage(new PublishedMessage(1, $topic, json_encode($payload), 1, false));
        });
    $client->shouldReceive('loop')->once()->with(true, true, 5);
    $client->shouldReceive('disconnect')->once();

    expect(fn () => $transport->publish($topic, $payload))->toThrow(RuntimeException::class, 'did not acknowledge');
});

it('finishes publishing when the broker acknowledges the QoS one message', function () {
    $client = Mockery::mock(MqttClient::class);
    $repository = new MemoryRepository;
    $transport = new PhpMqttTransport;
    (new ReflectionProperty(PhpMqttTransport::class, 'client'))->setValue($transport, $client);
    (new ReflectionProperty(PhpMqttTransport::class, 'publisherRepository'))->setValue($transport, $repository);
    $topic = 'rooms/v1/devices/ESP/schedule';
    $payload = ['pairing_revision' => 1, 'end_ms' => 0, 'previous_ms' => 0, 'issued_ms' => 1];
    $client->shouldReceive('publish')->once()->with($topic, json_encode($payload), 1, false);
    $client->shouldReceive('loop')->once()->with(true, true, 5);

    $transport->publish($topic, $payload);
});
