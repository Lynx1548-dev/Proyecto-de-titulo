<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Maintenance extends Model
{
    protected $fillable = ['vehicle_id', 'user_id', 'title', 'description', 'due_on', 'blocked_from', 'blocked_until', 'started_at', 'completed_at', 'status'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'blocked_from' => 'datetime', 'blocked_until' => 'datetime', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function scopeBlocking(Builder $query, string $endDate): Builder
    {
        return $query->where(function (Builder $maintenances) use ($endDate): void {
            $maintenances->where('status', 'in_progress')
                ->orWhere(fn (Builder $scheduled) => $scheduled->where('status', 'scheduled')->whereDate('due_on', '<=', $endDate));
        });
    }

    public function displayStatus(): string
    {
        $today = now(config('app.business_timezone'));
        $todayDate = $today->toDateString();
        $threeDaysFromNow = $today->copy()->addDays(3)->toDateString();

        return match ($this->status) {
            'scheduled' => $this->due_on->toDateString() <= $todayDate
                ? 'Pendiente'
                : ($this->due_on->toDateString() <= $threeDaysFromNow ? 'Próxima' : 'Programada'),
            'in_progress' => 'En curso',
            'completed' => 'Realizada',
            'cancelled' => 'Cancelada',
            default => $this->status,
        };
    }
}
