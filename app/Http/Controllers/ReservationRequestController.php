<?php

namespace App\Http\Controllers;

use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use App\Mail\ReservationRequestStatusMail;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ReservationRequestController extends Controller
{
    public static function selectedPeriod(Request $request): array
    {
        // These query parameters are protected by the signed route, independently of POST data.
        return Validator::make($request->query(), [
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now(config('app.business_timezone'))->toDateString()],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            '*.required' => 'Selecciona las fechas en el catálogo.',
            '*.date_format' => 'Selecciona fechas válidas en el catálogo.',
            'start_date.after_or_equal' => 'La fecha de retiro ya pasó. Selecciona otro período en el catálogo.',
            'end_date.after_or_equal' => 'La devolución no puede ser anterior al retiro.',
        ])->validate();
    }

    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $period = self::selectedPeriod($request);
        $contact = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'apellido' => ['required', 'string', 'max:150'],
            'rut' => ['required', 'string', 'max:20', 'regex:/^(?:\d{1,2}(?:\.\d{3}){2}|\d{7,8})-?[\dkK]$/'],
            'correo' => ['required', 'email', 'max:255'],
            'telefono' => ['required', 'string', 'min:7', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:255'],
        ], [
            '*.required' => 'Este campo es obligatorio.',
            '*.max' => 'Este campo no puede superar :max caracteres.',
            'correo.email' => 'Ingresa un correo electrónico válido.',
            'rut.regex' => 'Ingresa un RUT válido, por ejemplo 12.345.678-9.',
            'telefono.min' => 'Ingresa un teléfono válido.',
            'direccion.string' => 'Ingresa una dirección válida.',
        ]);

        DB::transaction(function () use ($vehicle, $period, $contact): void {
            Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            if (! Vehicle::query()->whereKey($vehicle->id)->availableBetween($period['start_date'], $period['end_date'])->exists()) {
                throw ValidationException::withMessages(['availability' => 'Este vehículo ya no está disponible en las fechas seleccionadas. Vuelve al catálogo para elegir otro.']);
            }

            $identity = [
                'vehicle_id' => $vehicle->id,
                'contact_rut' => strtoupper(str_replace(['.', '-', ' '], '', $contact['rut'])),
                'status' => 'pending',
            ];
            $existing = ReservationRequest::query()->where($identity)
                ->whereDate('start_date', $period['start_date'])->whereDate('end_date', $period['end_date'])->first();

            if ($existing) {
                return;
            }

            $reservationRequest = ReservationRequest::create($identity + $period + [
                'contact_first_name' => $contact['nombre'], 'contact_last_name' => $contact['apellido'],
                'contact_email' => $contact['correo'], 'contact_phone' => $contact['telefono'],
                'contact_address' => $contact['direccion'] ?? null,
            ]);
            Mail::to($reservationRequest->contact_email)->queue(new ReservationRequestStatusMail($reservationRequest, ReservationRequestStatusMail::RECEIVED));
            $staff = User::query()->where('is_active', true)->whereIn('role', ['admin', 'employee'])->get();

            Notification::make()
                ->title('Nueva solicitud de arriendo')
                ->body(sprintf(
                    'Patente %s · retiro %s · devolución %s',
                    $vehicle->license_plate,
                    $reservationRequest->start_date->format('d/m/Y'),
                    $reservationRequest->end_date->format('d/m/Y'),
                ))
                ->actions([
                    Action::make('view')
                        ->label('Ver solicitud')
                        ->url(ReservationRequestResource::getUrl('view', ['record' => $reservationRequest]))
                        ->markAsRead(),
                ])
                ->sendToDatabase($staff);
        });

        return redirect()->route('home', $period)->with('success', 'Solicitud recibida. Nuestro equipo la revisará y se pondrá en contacto contigo.');
    }
}
