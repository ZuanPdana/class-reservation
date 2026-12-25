<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsumedCodePeriod extends Model
{
    protected $fillable = [
        'access_grant_id', 'device_id', 'request_id', 'period', 'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'period' => 'integer',
            'consumed_at' => 'datetime',
        ];
    }

    public function grant(): BelongsTo
    {
        return $this->belongsTo(AccessGrant::class, 'access_grant_id');
    }
}
