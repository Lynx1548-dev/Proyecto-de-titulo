<?php

namespace App\Services;

use App\Models\Maintenance;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VehicleMaintenance
{
    public function activateDue(): int
    {
        $today = now(config('app.business_timezone'))->toDateString();
        $dueMaintenances = Maintenance::query()->where('status', 'scheduled')
            ->whereDate('due_on', '<=', $today)
            ->whereHas('vehicle', fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('due_on')->orderBy('id')->get(['id', 'vehicle_id']);
        $activated = 0;

        foreach ($dueMaintenances as $dueMaintenance) {
            $activated += DB::transaction(function () use ($dueMaintenance, $today): int {
                $vehicle = Vehicle::query()->whereKey($dueMaintenance->vehicle_id)->lockForUpdate()->first();
                $maintenance = Maintenance::query()->whereKey($dueMaintenance->id)->lockForUpdate()->first();

                if (! $vehicle || ! $vehicle->is_active || ! $maintenance || $maintenance->status !== 'scheduled' || $maintenance->due_on->toDateString() > $today) {
                    return 0;
                }

                if ($vehicle->maintenances()->where('status', 'in_progress')->exists()
                    || $this->hasConflictingRental($vehicle, $maintenance->due_on->toDateString())) {
                    return 0;
                }

                $maintenance->update(['status' => 'in_progress', 'started_at' => now()]);

                return 1;
            });
        }

        return $activated;
    }

    public function start(Vehicle $vehicle, int $userId, array $data, ?Maintenance $scheduled = null): void
    {
        DB::transaction(function () use ($vehicle, $userId, $data, $scheduled) {
            $vehicle = Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            if ($scheduled) {
                $scheduled = Maintenance::query()->whereKey($scheduled->id)->lockForUpdate()->firstOrFail();
                if ($scheduled->status !== 'scheduled' || $scheduled->vehicle_id !== $vehicle->id) {
                    throw ValidationException::withMessages(['maintenance' => 'Este mantenimiento ya no está pendiente.']);
                }
            }
            if (! $vehicle->is_active) {
                throw ValidationException::withMessages(['maintenance' => 'Reactiva el vehículo antes de ingresar una mantención.']);
            }
            if ($vehicle->maintenances()->where('status', 'in_progress')->exists()
                || $this->hasConflictingRental($vehicle, now(config('app.business_timezone'))->toDateString())) {
                throw ValidationException::withMessages(['maintenance' => 'El vehículo está arrendado, reservado o ya tiene una mantención en curso.']);
            }
            $end = filled($data['end_date'] ?? null) ? Carbon::parse($data['end_date'], config('app.business_timezone'))->addDay()->startOfDay()->subSecond()->utc() : null;
            if ($end && $end->lt(now())) {
                throw ValidationException::withMessages(['maintenance' => 'La fecha estimada de término no puede estar en el pasado.']);
            }
            $attributes = ['vehicle_id' => $vehicle->id, 'user_id' => $userId, 'title' => $data['title'],
                'description' => $data['description'] ?? null, 'due_on' => now(config('app.business_timezone'))->toDateString(),
                'blocked_from' => $end ? now() : null, 'blocked_until' => $end, 'started_at' => now(), 'status' => 'in_progress'];
            if ($scheduled) {
                $attributes['due_on'] = $scheduled->due_on;
                $scheduled->update($attributes);
            } else {
                Maintenance::create($attributes);
            }
        });
    }

    public function schedule(int $userId, array $data): void
    {
        DB::transaction(function () use ($userId, $data) {
            $vehicle = Vehicle::query()->whereKey($data['vehicle_id'])->lockForUpdate()->firstOrFail();
            if (! $vehicle->is_active) {
                throw ValidationException::withMessages(['maintenance' => 'No puedes programar mantenimientos para un vehículo desactivado.']);
            }
            Maintenance::create(['vehicle_id' => $vehicle->id, 'user_id' => $userId, 'title' => $data['title'], 'description' => $data['description'] ?? null, 'due_on' => $data['due_on'], 'status' => 'scheduled']);
            DB::afterCommit(fn () => $this->activateDue());
        });
    }

    public function cancel(Maintenance $maintenance): void
    {
        DB::transaction(function () use ($maintenance) {
            Vehicle::query()->whereKey($maintenance->vehicle_id)->lockForUpdate()->firstOrFail();
            $maintenance = Maintenance::query()->whereKey($maintenance->id)->lockForUpdate()->firstOrFail();
            if ($maintenance->status !== 'scheduled') {
                throw ValidationException::withMessages(['maintenance' => 'Solo puedes cancelar mantenimientos programados.']);
            }
            $maintenance->update(['status' => 'cancelled']);
        });
    }

    public function complete(Vehicle $vehicle, ?Maintenance $record = null): void
    {
        DB::transaction(function () use ($vehicle, $record) {
            Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            $maintenance = $vehicle->maintenances()->where('status', 'in_progress')->when($record, fn ($query) => $query->whereKey($record->id))->lockForUpdate()->first();
            if (! $maintenance) {
                throw ValidationException::withMessages(['maintenance' => 'No hay una mantención en curso.']);
            }
            $maintenance->update(['status' => 'completed', 'completed_at' => now()]);
        });
    }

    private function hasConflictingRental(Vehicle $vehicle, string $blockedFrom): bool
    {
        return $vehicle->rentals()->where(function (Builder $rentals) use ($blockedFrom): void {
            $rentals->where('status', 'active')
                ->orWhere(function (Builder $rentals) use ($blockedFrom): void {
                    $rentals->where('status', 'reserved')
                        ->where(function (Builder $rentals) use ($blockedFrom): void {
                            $rentals->overdue()->orWhereDate('end_date', '>=', $blockedFrom);
                        });
                });
        })->exists();
    }
}
