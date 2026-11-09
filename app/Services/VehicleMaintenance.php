<?php

namespace App\Services;

use App\Filament\Resources\Maintenances\MaintenanceResource;
use App\Models\Maintenance;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as NotificationFacade;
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

    public function notifyAlerts(): int
    {
        $today = now(config('app.business_timezone'))->toDateString();
        $latestReminderDate = now(config('app.business_timezone'))->addDays(3)->toDateString();
        $staff = User::query()->where('is_active', true)->whereIn('role', ['admin', 'employee'])->get();
        $maintenances = Maintenance::query()->whereHas('vehicle', fn (Builder $query) => $query->where('is_active', true))
            ->where(fn (Builder $query) => $query->where('status', 'in_progress')
                ->orWhere(fn (Builder $query) => $query->where('status', 'scheduled')->whereDate('due_on', '<=', $latestReminderDate)))
            ->orderBy('due_on')->orderBy('id')->get(['id']);
        $sent = 0;

        foreach ($maintenances as $candidate) {
            $sent += DB::transaction(function () use ($candidate, $staff, $today, $latestReminderDate): int {
                $maintenance = Maintenance::query()->with('vehicle')->whereKey($candidate->id)->lockForUpdate()->first();

                if (! $maintenance || ! $maintenance->vehicle->is_active
                    || ! in_array($maintenance->status, ['in_progress', 'scheduled'], true)
                    || ($maintenance->status === 'scheduled' && $maintenance->due_on->toDateString() > $latestReminderDate)) {
                    return 0;
                }

                $alertState = match (true) {
                    $maintenance->status === 'in_progress' => 'in_progress',
                    $maintenance->due_on->toDateString() <= $today => 'scheduled_pending',
                    default => 'scheduled_upcoming',
                };
                $sentForMaintenance = 0;

                foreach ($staff as $user) {
                    $delivery = DB::table('maintenance_alert_deliveries')
                        ->where('maintenance_id', $maintenance->id)
                        ->where('user_id', $user->id)
                        ->where('alert_state', $alertState)
                        ->lockForUpdate()
                        ->first();

                    if ($delivery && Carbon::parse($delivery->last_sent_at)->gt(now()->subDay())) {
                        continue;
                    }

                    $existingNotification = $user->notifications()
                        ->where('data->viewData->maintenance_id', $maintenance->id)
                        ->where('data->viewData->alert_state', $alertState)
                        ->first(['created_at']);

                    if ($existingNotification) {
                        if (! $delivery) {
                            $createdAt = Carbon::parse($existingNotification->created_at);
                            DB::table('maintenance_alert_deliveries')->insert([
                                'maintenance_id' => $maintenance->id,
                                'user_id' => $user->id,
                                'alert_state' => $alertState,
                                'last_sent_at' => $createdAt,
                                'created_at' => $createdAt,
                                'updated_at' => $createdAt,
                            ]);
                        }

                        continue;
                    }

                    $sentAt = now();
                    if ($delivery) {
                        DB::table('maintenance_alert_deliveries')->where('id', $delivery->id)->update([
                            'last_sent_at' => $sentAt,
                            'updated_at' => $sentAt,
                        ]);
                    } else {
                        DB::table('maintenance_alert_deliveries')->insert([
                            'maintenance_id' => $maintenance->id,
                            'user_id' => $user->id,
                            'alert_state' => $alertState,
                            'last_sent_at' => $sentAt,
                            'created_at' => $sentAt,
                            'updated_at' => $sentAt,
                        ]);
                    }

                    $notification = Notification::make()
                        ->title(match ($alertState) {
                            'in_progress' => 'Mantención en curso',
                            'scheduled_pending' => 'Mantención pendiente de inicio',
                            default => 'Próxima mantención',
                        })
                        ->body("{$maintenance->vehicle->license_plate} — {$maintenance->title}. Fecha programada: {$maintenance->due_on->format('d/m/Y')}.")
                        ->icon(Heroicon::OutlinedWrenchScrewdriver)
                        ->iconColor($alertState === 'in_progress' ? 'info' : 'warning')
                        ->viewData(['maintenance_id' => $maintenance->id, 'alert_state' => $alertState])
                        ->actions([
                            Action::make('view')->label('Ver mantenciones')
                                ->url(MaintenanceResource::getUrl('index', panel: 'admin'))
                                ->markAsRead(),
                        ]);

                    NotificationFacade::sendNow($user, $notification->toDatabase());
                    $sentForMaintenance++;
                }

                return $sentForMaintenance;
            });
        }

        return $sent;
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
