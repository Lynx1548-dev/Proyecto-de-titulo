<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Rental extends Model
{
    protected $fillable = ['reservation_request_id', 'customer_id', 'vehicle_id', 'created_by_user_id',
        'start_date', 'end_date', 'agreed_daily_rate', 'discount', 'status', 'delivered_at', 'returned_at'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'agreed_daily_rate' => 'decimal:2',
            'delivered_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function scopeOverlappingPeriod(Builder $query, string $startDate, string $endDate): Builder
    {
        $endExclusive = $startDate === $endDate
            ? Carbon::parse($endDate)->addDay()->toDateString()
            : $endDate;

        return $query->where(function (Builder $query) use ($startDate, $endExclusive): void {
            $query->where(function (Builder $rentals) use ($startDate, $endExclusive): void {
                $rentals->whereColumn('start_date', '<', 'end_date')
                    ->where('start_date', '<', $endExclusive)
                    ->where('end_date', '>', $startDate);
            })->orWhere(function (Builder $rentals) use ($startDate, $endExclusive): void {
                $rentals->whereColumn('start_date', '=', 'end_date')
                    ->where('start_date', '>=', $startDate)
                    ->where('start_date', '<', $endExclusive);
            });
        });
    }

    public function canStartToday(): bool
    {
        if ($this->status !== 'reserved') {
            return false;
        }

        $today = now(config('app.business_timezone'))->toDateString();
        $startDate = $this->start_date->toDateString();
        $endDate = $this->end_date->toDateString();

        return $startDate <= $today && ($endDate > $today || ($startDate === $today && $endDate === $today));
    }

    public function scopeOverdue(Builder $query): Builder
    {
        $today = now(config('app.business_timezone'))->toDateString();

        return $query->where(function (Builder $query) use ($today): void {
            $query->where(fn (Builder $query) => $query->where('status', 'reserved')->whereDate('start_date', '<', $today))
                ->orWhere(fn (Builder $query) => $query->where('status', 'active')->whereDate('end_date', '<', $today));
        });
    }

    public function isOverdue(): bool
    {
        $today = now(config('app.business_timezone'))->toDateString();

        return ($this->status === 'reserved' && $this->start_date->toDateString() < $today)
            || ($this->status === 'active' && $this->end_date->toDateString() < $today);
    }

    public function displayStatus(): string
    {
        return $this->isOverdue() ? 'Atrasado' : match ($this->status) {
            'reserved' => 'Reservado', 'active' => 'Activo', 'completed' => 'Finalizado', 'cancelled' => 'Cancelado', default => $this->status,
        };
    }
}
