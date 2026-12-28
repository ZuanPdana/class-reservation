<?php

namespace App\Models;

use App\Services\AdminNotifier;
use Database\Factories\ReportFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Report extends Model
{
    /** @use HasFactory<ReportFactory> */
    use HasFactory;

    public const STATUSES = ['Baru', 'Diproses', 'Selesai'];

    protected $fillable = [
        'submitter_id', 'recipient_id', 'room_id', 'reservation_id',
        'subject', 'type', 'description', 'status',
    ];

    protected $attributes = ['status' => 'Baru'];

    protected static function booted(): void
    {
        static::created(function (Report $report): void {
            if (! $report->isAddressedToAdmin()) {
                return;
            }

            app(AdminNotifier::class)->notify(
                'report:'.$report->id,
                'Laporan baru '.$report->number(),
                $report->subject,
                route('admin.reports.show', $report, false),
            );
        });
    }

    /**
     * Admin-addressed reports have no specific recipient or an Admin recipient.
     * Reports sent to a Pengelola stay private to that Pengelola.
     */
    #[Scope]
    protected function addressedToAdmin(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->whereNull('recipient_id')
                ->orWhereHas('recipient', fn (Builder $recipient) => $recipient->where('role', 'Admin'));
        });
    }

    #[Scope]
    protected function unresolved(Builder $query): void
    {
        $query->whereIn('status', ['Baru', 'Diproses']);
    }

    public function isAddressedToAdmin(): bool
    {
        return $this->recipient_id === null || $this->recipient()->value('role') === 'Admin';
    }

    public function number(): string
    {
        return 'LPR-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitter_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class)->withTrashed();
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ReportMessage::class);
    }
}
