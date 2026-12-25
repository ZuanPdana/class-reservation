<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ActivityLogger
{
    private const SENSITIVE_KEYS = '/password|secret|token|totp|otp|digits|keypad|credential|certificate|kata_sandi/i';

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(
        ?User $actor,
        string $action,
        string $targetLabel,
        ?Model $target = null,
        string $outcome = 'Berhasil',
        ?string $description = null,
        array $properties = [],
    ): ActivityLog {
        return ActivityLog::create([
            'actor_id' => $actor?->id,
            'action' => $action,
            'target_type' => $target?->getMorphClass(),
            'target_id' => $target?->getKey(),
            'target_label' => Str::limit($targetLabel, 200),
            'outcome' => $outcome,
            'description' => $description,
            'properties' => $properties === [] ? null : $this->redact($properties),
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEYS, $key) === 1) {
                $data[$key] = '[disembunyikan]';
            } elseif (is_array($value)) {
                $data[$key] = $this->redact($value);
            }
        }

        return $data;
    }
}
