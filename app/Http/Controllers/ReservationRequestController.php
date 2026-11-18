<?php

namespace App\Http\Controllers;

use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use App\Mail\ReservationRequestStatusMail;
use App\Models\Customer;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\RentalPeriod;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;

class ReservationRequestController extends Controller
{
    /** Catalog filters signed into each request link, along with its page, so every tab returns to the results it came from. */
    public const RESULTS_FILTERS = ['transmission', 'category', 'min_price', 'max_price'];

    /** Shared by the form and its submission: an altered link is rejected, while an authentic expired one returns to the catalog with its period. */
    public static function selectedPeriod(Request $request): array
    {
        abort_unless(URL::hasCorrectSignature($request), 403);
        self::abortIfPeriodExpired($request);
        $period = RentalPeriod::validate($request->query());

        if (! URL::signatureHasNotExpired($request)) {
            throw new HttpResponseException(redirect()->to(self::catalogUrl($request, $period))
                ->with('notice', 'El enlace para solicitar el vehículo venció. Elige nuevamente un vehículo del catálogo.'));
        }

        return $period;
    }

    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $period = self::selectedPeriod($request);

        // Checked before contact validation so a lost vehicle never bounces back to its now-unavailable form.
        if (! self::isAvailable($vehicle, $period)) {
            return self::backToCatalog($request, $period);
        }

        $nameRules = ['required', 'string', 'max:150', "regex:/^[\\pL\\pM .'’-]+$/u"];
        $contact = $request->validate([
            'nombre' => $nameRules,
            'apellido' => $nameRules,
            'rut' => ['bail', 'required', 'string', 'max:20', 'regex:/^(?:\d{1,2}(?:\.\d{3}){2}|\d{7,8})-?[\dkK]$/',
                function (string $attribute, string $value, Closure $fail): void {
                    if (! Customer::hasValidRutCheckDigit($value)) {
                        $fail('El dígito verificador del RUT no es válido.');
                    }
                }],
            'correo' => ['required', 'email', 'max:255'],
            'telefono' => ['required', 'string', 'encoding:UTF-8', 'min:7', 'max:30'],
            'direccion' => ['nullable', 'string', 'encoding:UTF-8', 'max:255'],
        ], [
            '*.required' => 'Este campo es obligatorio.',
            '*.max' => 'Este campo no puede superar :max caracteres.',
            '*.encoding' => 'Este campo contiene caracteres no válidos.',
            'nombre.regex' => 'El nombre solo puede contener letras, espacios, puntos, apóstrofos y guiones.',
            'apellido.regex' => 'El apellido solo puede contener letras, espacios, puntos, apóstrofos y guiones.',
            'correo.email' => 'Ingresa un correo electrónico válido.',
            'rut.regex' => 'Ingresa un RUT válido, por ejemplo 12.345.678-5.',
            'telefono.min' => 'Ingresa un teléfono válido.',
            'direccion.string' => 'Ingresa una dirección válida.',
        ]);

        $isAvailable = DB::transaction(function () use ($vehicle, $period, $contact): bool {
            Vehicle::query()->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            if (! self::isAvailable($vehicle, $period)) {
                return false;
            }

            $identity = [
                'vehicle_id' => $vehicle->id,
                'contact_rut' => strtoupper(str_replace(['.', '-', ' '], '', $contact['rut'])),
                'status' => 'pending',
            ];
            $existing = ReservationRequest::query()->where($identity)
                ->whereDate('start_date', $period['start_date'])->whereDate('end_date', $period['end_date'])
                ->where('start_time', $period['start_time'])->where('end_time', $period['end_time'])->first();

            if ($existing) {
                return true;
            }

            $reservationRequest = ReservationRequest::create($identity + $period + [
                'contact_first_name' => $contact['nombre'], 'contact_last_name' => $contact['apellido'],
                'contact_email' => $contact['correo'], 'contact_phone' => $contact['telefono'],
                'contact_address' => $contact['direccion'] ?? null,
            ]);
            Mail::to($reservationRequest->contact_email)->queue(new ReservationRequestStatusMail($reservationRequest, ReservationRequestStatusMail::RECEIVED));
            $staff = User::query()->where('is_active', true)->whereIn('role', ['admin', 'employee'])->get();

            $notification = Notification::make()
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
                ]);

            NotificationFacade::sendNow($staff, $notification->toDatabase());

            return true;
        });

        if (! $isAvailable) {
            return self::backToCatalog($request, $period);
        }

        return redirect()->to(self::catalogUrl($request, $period))->with('success', 'Solicitud recibida. Nuestro equipo la revisará y se pondrá en contacto contigo.');
    }

    /** @param  array{start_date: string, end_date: string, start_time: string, end_time: string}  $period */
    public static function isAvailable(Vehicle $vehicle, array $period): bool
    {
        return Vehicle::query()->whereKey($vehicle->id)->availableBetween($period['start_date'], $period['end_date'], $period['start_time'])->exists();
    }

    /** @param  array{start_date: string, end_date: string, start_time: string, end_time: string}  $period */
    public static function backToCatalog(Request $request, array $period): RedirectResponse
    {
        return redirect()->to(self::catalogUrl($request, $period))->with('notice', 'Este vehículo ya no está disponible en las fechas seleccionadas. Elige otro vehículo del catálogo.');
    }

    /**
     * The results page a signed request link came from; call it only after the signature was checked.
     *
     * @param  array{start_date: string, end_date: string, start_time: string, end_time: string}  $period
     */
    public static function catalogUrl(Request $request, array $period): string
    {
        return route('vehicles', $period + Arr::only($request->query(), [...self::RESULTS_FILTERS, 'page']));
    }

    /** An expired period would fail again on the previous page, so the client restarts from a clean catalog. */
    public static function abortIfPeriodExpired(Request $request): void
    {
        $input = $request->query();
        if (Validator::make($input, ['start_date' => ['required', 'date_format:Y-m-d'], 'start_time' => ['nullable', 'date_format:H:i']])->fails()) {
            return;
        }

        $now = now(config('app.business_timezone'));
        $hasExpired = filled($input['start_time'] ?? null)
            ? $now->format('Y-m-d H:i') >= $input['start_date'].' '.$input['start_time']
            : $input['start_date'] < $now->toDateString();

        if ($hasExpired) {
            throw new HttpResponseException(redirect()->route('home')->with('notice', 'El retiro seleccionado ya pasó. Elige nuevas fechas y horas.'));
        }
    }
}
