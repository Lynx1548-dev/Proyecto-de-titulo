<?php

namespace App\Services;

use App\Models\Maintenance;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VehicleMaintenance
{
    public function start(Vehicle $vehicle, int $userId, array $data): void
    {
        DB::transaction(function () use ($vehicle, $userId, $data) {
            $vehicle = Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            if (! $vehicle->is_active) {
                throw ValidationException::withMessages(['maintenance' => 'Reactiva el vehículo antes de ingresar una mantención.']);
            }
            if ($vehicle->rentals()->where('status', 'active')->exists() || $vehicle->maintenances()->where('status', 'in_progress')->exists()) {
                throw ValidationException::withMessages(['maintenance' => 'El vehículo está arrendado o ya tiene una mantención en curso.']);
            }
            $end = filled($data['end_date'] ?? null) ? Carbon::parse($data['end_date'])->endOfDay() : null;
            if ($end && $end->lt(now())) {
                throw ValidationException::withMessages(['maintenance' => 'La fecha estimada de término no puede estar en el pasado.']);
            }
            if ($vehicle->rentals()->where('status', 'reserved')->where('end_date', '>=', now('America/Santiago')->toDateString())
                ->when($end, fn ($query) => $query->where('start_date', '<=', $end->toDateString()))->exists()) {
                throw ValidationException::withMessages(['maintenance' => 'La mantención se cruza con una reserva. Indica una fecha de término anterior o resuelve la reserva primero.']);
            }
            Maintenance::create(['vehicle_id' => $vehicle->id, 'user_id' => $userId, 'title' => $data['title'],
                'description' => $data['description'] ?? null, 'due_on' => now('America/Santiago')->toDateString(),
                'blocked_from' => $end ? now() : null, 'blocked_until' => $end, 'started_at' => now(), 'status' => 'in_progress']);
        });
    }

    public function complete(Vehicle $vehicle): void
    {
        DB::transaction(function () use ($vehicle) {
            Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();
            $maintenance = $vehicle->maintenances()->where('status', 'in_progress')->lockForUpdate()->first();
            if (! $maintenance) {
                throw ValidationException::withMessages(['maintenance' => 'No hay una mantención en curso.']);
            }
            $maintenance->update(['status' => 'completed', 'completed_at' => now()]);
        });
    }
}
