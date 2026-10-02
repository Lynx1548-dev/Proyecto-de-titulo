<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function isOverdue(): bool
    {
        $today = now('America/Santiago')->toDateString();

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
