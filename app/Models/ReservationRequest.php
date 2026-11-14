<?php

namespace App\Models;

use App\Models\Concerns\ResolvesPositiveIntegerRouteKeys;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReservationRequest extends Model
{
    use ResolvesPositiveIntegerRouteKeys;

    protected $fillable = [
        'vehicle_id', 'contact_first_name', 'contact_last_name', 'contact_rut', 'contact_email',
        'contact_phone', 'contact_address', 'start_date', 'end_date', 'start_time', 'end_time', 'status', 'resolved_by_user_id', 'resolved_at', 'resolution_source', 'rejection_reason',
    ];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'resolved_at' => 'datetime'];
    }

    public function estimatedAmount(): float
    {
        $billableDays = max(1, (int) $this->start_date->diffInDays($this->end_date));

        return (float) $this->vehicle->daily_rate * $billableDays;
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
