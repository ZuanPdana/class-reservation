<?php

namespace App\Models;

use App\Services\AdminNotifier;
use Database\Factories\DeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    public const HEARTBEAT_TIMEOUT_SECONDS = 90;

    public const SENSOR_FRESH_SECONDS = 300;

    protected $fillable = [
        'device_id', 'name', 'mqtt_client_id', 'mqtt_username',
        'mqtt_password_encrypted', 'status', 'firmware_version',
        'last_heartbeat_at', 'last_sensor_at', 'door_state', 'is_active',
    ];

    protected $hidden = ['mqtt_password_encrypted'];

    protected function casts(): array
    {
        return [
            'mqtt_password_encrypted' => 'encrypted',
            'last_heartbeat_at' => 'datetime',
            'last_sensor_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public static function freshHeartbeatThreshold(): string
    {
        return now('UTC')->subSeconds(self::HEARTBEAT_TIMEOUT_SECONDS)->toDateTimeString();
    }

    /** Offline bookkeeping run by the scheduler. */
    public static function markStaleOffline(): void
    {
        $stale = static::query()
            ->where('is_active', true)
            ->where(function (Builder $query): void {
                $query->whereNull('last_heartbeat_at')
                    ->orWhere('last_heartbeat_at', '<', self::freshHeartbeatThreshold());
            });

        (clone $stale)->where('status', 'online')->get()->each->markDisconnected();
        $stale->update(['status' => 'offline']);
    }

    public function markDisconnected(): void
    {
        $this->update(['status' => 'offline']);

        app(AdminNotifier::class)->notify(
            'device-offline:'.$this->id,
            'Perangkat terputus',
            $this->name.' ('.$this->device_id.') tidak lagi terhubung.',
            route('admin.devices.show', $this, false),
        );
    }

    #[Scope]
    protected function enabled(Builder $query): void
    {
        $query->where('devices.is_active', true);
    }

    /** Enabled devices reporting online with a heartbeat inside the timeout window. */
    #[Scope]
    protected function connected(Builder $query): void
    {
        $query->where('devices.is_active', true)
            ->where('devices.status', 'online')
            ->where('devices.last_heartbeat_at', '>=', self::freshHeartbeatThreshold());
    }

    #[Scope]
    protected function disconnected(Builder $query): void
    {
        $query->where('devices.is_active', true)
            ->where(function (Builder $query): void {
                $query->where('devices.status', '!=', 'online')
                    ->orWhereNull('devices.last_heartbeat_at')
                    ->orWhere('devices.last_heartbeat_at', '<', self::freshHeartbeatThreshold());
            });
    }

    #[Scope]
    protected function unpaired(Builder $query): void
    {
        $query->where('devices.is_active', true)->whereDoesntHave('activePairing');
    }

    public function isConnected(): bool
    {
        return $this->is_active
            && $this->status === 'online'
            && $this->last_heartbeat_at !== null
            && $this->last_heartbeat_at->gte(now()->subSeconds(self::HEARTBEAT_TIMEOUT_SECONDS));
    }

    public function connectivityLabel(): string
    {
        return match (true) {
            ! $this->is_active => 'Nonaktif',
            $this->isConnected() => 'Terhubung',
            $this->status === 'online' => 'Data Usang',
            $this->last_heartbeat_at === null => 'Belum Pernah Terhubung',
            default => 'Terputus',
        };
    }

    public function provisioningLabel(): string
    {
        return $this->getRawOriginal('mqtt_password_encrypted') === null
            ? 'Belum Diprovisikan'
            : 'Kredensial Dibuat';
    }

    public function hasFreshSensorReading(): bool
    {
        return $this->is_active
            && $this->last_sensor_at !== null
            && $this->last_sensor_at->gte(now()->subSeconds(self::SENSOR_FRESH_SECONDS));
    }

    public function supportsManualLock(): bool
    {
        return in_array($this->device_id, config('services.door_control.lock_supported_device_ids', []), true);
    }

    public function hasFreshClosedDoorReading(): bool
    {
        return $this->hasFreshSensorReading()
            && $this->last_sensor_at->lte(now('UTC'))
            && $this->door_state === 'closed';
    }

    public function doorStateLabel(): string
    {
        if (! $this->hasFreshSensorReading()) {
            return 'Status Tidak Diketahui';
        }

        return match ($this->door_state) {
            'open' => 'Pintu Terbuka',
            'closed' => 'Pintu Tertutup',
            default => 'Status Tidak Diketahui',
        };
    }

    public function pairings(): HasMany
    {
        return $this->hasMany(RoomPairing::class);
    }

    public function activePairing(): HasOne
    {
        return $this->hasOne(RoomPairing::class)->whereNull('unpaired_at');
    }

    public function accessCommands(): HasMany
    {
        return $this->hasMany(AccessCommand::class);
    }
}
