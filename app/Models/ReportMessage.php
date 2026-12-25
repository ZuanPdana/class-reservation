<?php

namespace App\Models;

use Database\Factories\ReportMessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportMessage extends Model
{
    /** @use HasFactory<ReportMessageFactory> */
    use HasFactory;

    protected $fillable = ['report_id', 'user_id', 'body', 'status_after'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
