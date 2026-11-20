<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rental extends Model
{
    protected $fillable = ['reservation_request_id', 'customer_id', 'vehicle_id', 'created_by_user_id', 'cancelled_by_user_id',
        'start_date', 'end_date', 'start_time', 'end_time', 'agreed_daily_rate', 'discount', 'status', 'delivered_at', 'returned_at',
        'cancellation_reason', 'cancelled_at'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'agreed_daily_rate' => 'decimal:2',
            'delivered_at' => 'datetime', 'returned_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function scopeOverlappingPeriod(Builder $query, string $startDate, string $endDate): Builder
    {
        return $query->whereDate('start_date', '<=', $endDate)
            ->whereDate('end_date', '>=', $startDate);
    }

    public function canStartToday(): bool
    {
        if ($this->status !== 'reserved') {
            return false;
        }

        $now = now(config('app.business_timezone'));
        $today = $now->toDateString();
        $startDate = $this->start_date->toDateString();
        $endDate = $this->end_date->toDateString();

        // Unknown historical return times keep the whole-day window.
        return $startDate <= $today && ($endDate > $today || ($startDate === $today && $endDate === $today
            && ($this->end_time === null || $now->lt($now->copy()->setTimeFromTimeString($this->end_time)))));
    }

    public function scopeOverdue(Builder $query): Builder
    {
        $now = now(config('app.business_timezone'));
        $today = $now->toDateString();

        return $query->where(function (Builder $query) use ($now, $today): void {
            $query->where(fn (Builder $query) => $query->where('status', 'reserved')->where(fn (Builder $query) => $query->whereDate('start_date', '<', $today)
                ->orWhere(fn (Builder $query) => $query->whereDate('end_date', $today)->whereNotNull('end_time')
                    ->whereTime('end_time', '<=', $now->format('H:i:s')))))
                ->orWhere(fn (Builder $query) => $query->where('status', 'active')->where(fn (Builder $query) => $query->whereDate('end_date', '<', $today)
                    ->orWhere(fn (Builder $query) => $query->whereDate('end_date', $today)
                        ->whereTime('end_time', '<', $now->format('H:i')))));
        });
    }

    public function isOverdue(): bool
    {
        $now = now(config('app.business_timezone'));
        $today = $now->toDateString();

        return ($this->status === 'reserved' && ($this->start_date->toDateString() < $today || ($this->end_time !== null
                && $this->end_date->toDateString() === $today && $now->gte($now->copy()->setTimeFromTimeString($this->end_time)))))
            || ($this->status === 'active' && ($this->end_time === null
                ? $this->end_date->toDateString() < $today
                : $this->end_date->toDateString().' '.substr($this->end_time, 0, 5) < $now->format('Y-m-d H:i')));
    }

    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'Atrasado' : match ($this->status) {
            'reserved' => 'Reservado', 'active' => 'Activo', 'completed' => 'Finalizado', 'cancelled' => 'Cancelado', default => $this->status,
        };
    }
}
