<?php

namespace App\Services;

use App\Mail\RentalCancelledMail;
use App\Mail\RentalCustomerCancellationMail;
use App\Mail\RentalStartedMail;
use App\Mail\ReservationRequestStatusMail;
use App\Models\Customer;
use App\Models\Rental;
use App\Models\ReservationRequest;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class RentalWorkflow
{
    public function approve(ReservationRequest $request, int $userId): Rental
    {
        return DB::transaction(function () use ($request, $userId) {
            $vehicle = Vehicle::query()->whereKey($request->vehicle_id)->lockForUpdate()->firstOrFail();
            $request = ReservationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->ensure($request->status === 'pending', 'Esta solicitud ya fue resuelta.');
            $this->ensure($request->start_time !== null && $request->end_time !== null, 'Esta solicitud antigua no tiene horas pactadas. El cliente debe enviar una nueva solicitud.');
            RentalPeriod::validate([
                'start_date' => $request->start_date->toDateString(), 'end_date' => $request->end_date->toDateString(),
                'start_time' => $request->start_time ? substr($request->start_time, 0, 5) : null,
                'end_time' => $request->end_time ? substr($request->end_time, 0, 5) : null,
            ]);
            $startDate = $request->start_date->toDateString();
            $endDate = $request->end_date->toDateString();
            if (! Vehicle::query()->whereKey($vehicle->id)->availableBetween($startDate, $endDate, substr($request->start_time, 0, 5))->exists()) {
                throw ValidationException::withMessages(['workflow' => $this->unavailabilityReason($vehicle, $startDate, $endDate)]);
            }
            $rut = Customer::normalizeRut($request->contact_rut);
            $customer = Customer::withTrashed()->whereRaw("UPPER(REPLACE(REPLACE(REPLACE(rut, '.', ''), '-', ''), ' ', '')) = ?", [$rut])->first()
                ?? Customer::firstOrCreate(['rut' => $rut], ['first_name' => $request->contact_first_name, 'last_name' => $request->contact_last_name,
                    'email' => $request->contact_email, 'phone' => $request->contact_phone, 'address' => $request->contact_address]);
            if ($customer->trashed()) {
                $customer->restore();
            }
            if (filled($request->contact_address) && $customer->address !== $request->contact_address) {
                $customer->update(['address' => $request->contact_address]);
            }
            $rental = Rental::create(['reservation_request_id' => $request->id, 'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id, 'created_by_user_id' => $userId,
                'start_date' => $request->start_date->toDateString(), 'end_date' => $request->end_date->toDateString(),
                'start_time' => $request->start_time, 'end_time' => $request->end_time,
                'agreed_daily_rate' => $vehicle->daily_rate, 'discount' => 0, 'status' => 'reserved', 'delivered_at' => null]);
            $request->update(['status' => 'approved', 'resolved_by_user_id' => $userId, 'resolved_at' => now(), 'resolution_source' => 'manual', 'rejection_reason' => null]);
            Mail::to($request->contact_email)->queue(new ReservationRequestStatusMail($request, ReservationRequestStatusMail::APPROVED));

            return $rental;
        });
    }

    public function reject(ReservationRequest $request, int $userId, string $reason): void
    {
        DB::transaction(function () use ($request, $userId, $reason) {
            $request = ReservationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $this->ensure($request->status === 'pending', 'Esta solicitud ya fue resuelta.');
            $this->ensure(trim($reason) !== '', 'Indica el motivo de rechazo.');
            $request->update(['status' => 'rejected', 'resolved_by_user_id' => $userId, 'resolved_at' => now(), 'resolution_source' => 'manual', 'rejection_reason' => trim($reason)]);
            Mail::to($request->contact_email)->queue(new ReservationRequestStatusMail($request, ReservationRequestStatusMail::REJECTED));
        });
    }

    public function start(Rental $rental): void
    {
        DB::transaction(function () use ($rental) {
            $vehicle = Vehicle::query()->whereKey($rental->vehicle_id)->lockForUpdate()->firstOrFail();
            $rental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $this->ensure($rental->status === 'reserved', 'Este arriendo ya no está reservado.');
            $this->ensure($rental->canStartToday(), 'Solo puedes iniciar el arriendo dentro de su período solicitado.');
            $deliveredAt = now();
            $dayStart = $deliveredAt->copy()->setTimezone(config('app.business_timezone'))->startOfDay()->utc();
            $cleanupStart = $deliveredAt->copy()->subHours(2);
            $blocked = $vehicle->rentals()->where('id', '!=', $rental->id)
                ->where(function (Builder $conflicts) use ($dayStart, $cleanupStart): void {
                    $conflicts->where('status', 'active')
                        ->orWhere(fn (Builder $completed) => $completed->where('status', 'completed')
                            ->where(fn (Builder $returned) => $returned->where('returned_at', '>=', $dayStart)
                                ->orWhere('returned_at', '>', $cleanupStart)));
                })->exists();
            $this->ensure(! $blocked, 'El vehículo no está disponible para la entrega: tiene otro arriendo activo o una devolución en período de bloqueo o limpieza.');
            $rental->update(['status' => 'active', 'delivered_at' => $deliveredAt]);
            Mail::to($rental->customer->email)->queue(new RentalStartedMail($rental));
        });
    }

    public function complete(Rental $rental): void
    {
        DB::transaction(function () use ($rental) {
            $rental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $this->ensure($rental->status === 'active', 'Solo puedes finalizar un arriendo activo.');
            $rental->update(['status' => 'completed', 'returned_at' => now()]);
        });
    }

    public function cancelBeforePickup(Rental $rental, int $userId, string $reason): void
    {
        DB::transaction(function () use ($rental, $userId, $reason) {
            $rental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $today = now(config('app.business_timezone'))->toDateString();
            $this->ensure($rental->status === 'reserved' && $rental->start_date->toDateString() > $today, 'Solo puedes cancelar una reserva antes del día de retiro.');
            $this->ensure(trim($reason) !== '', 'Indica el motivo de cancelación.');

            $rental->update([
                'status' => 'cancelled',
                'cancellation_reason' => trim($reason),
                'cancelled_by_user_id' => $userId,
                'cancelled_at' => now(),
            ]);
            Mail::to($rental->customer->email)->queue(new RentalCustomerCancellationMail($rental));
        });
    }

    public function closeReservation(Rental $rental): void
    {
        DB::transaction(function () use ($rental) {
            $rental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $this->ensure($rental->status === 'reserved' && $rental->isOverdue(), 'Solo puedes cerrar una reserva que no se retiró a tiempo.');
            $rental->update(['status' => 'cancelled']);
            Mail::to($rental->customer->email)->queue(new RentalCancelledMail($rental));
        });
    }

    /**
     * Explains why availableBetween() rejected the vehicle; the 2-hour cleanup window after a return falls through to the generic message.
     */
    private function unavailabilityReason(Vehicle $vehicle, string $startDate, string $endDate): string
    {
        return match (true) {
            ! $vehicle->is_active => 'El vehículo está desactivado.',
            $vehicle->maintenances()->blocking($endDate)->exists() => 'El vehículo tiene una mantención en curso o programada dentro del período.',
            $vehicle->rentals()->whereIn('status', ['reserved', 'active'])->overdue()->exists() => 'El vehículo tiene una reserva o arriendo atrasado sin resolver.',
            $vehicle->rentals()->whereIn('status', ['reserved', 'active'])->overlappingPeriod($startDate, $endDate)->exists() => 'El vehículo tiene otro arriendo que se superpone con este período.',
            default => 'El vehículo ya no está disponible para ese período.',
        };
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['workflow' => $message]);
        }
    }
}
