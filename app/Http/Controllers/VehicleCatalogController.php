<?php

namespace App\Http\Controllers;

use App\Models\Vehicle;
use App\Services\RentalPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VehicleCatalogController extends Controller
{
    /** Searches bookmarked before the results moved to /vehiculos open there, unless the catalog just rejected them back here. */
    public function home(Request $request): Response|RedirectResponse
    {
        if ($request->filled(['start_date', 'end_date']) && ! $request->session()->has('errors')) {
            return redirect()->route('vehicles', $request->query() + ['bookmark' => 1]);
        }

        $request->session()->forget('catalog.period');
        $calendar = $this->businessCalendar();
        $period = ['start_date', 'end_date', 'start_time', 'end_time'];
        // The search form only shows period errors, so a rejected filter from an old bookmark is explained in a notice.
        $filterErrors = Arr::except($request->session()->get('errors')?->getMessages() ?? [], $period);
        if ($filterErrors) {
            $request->session()->now('notice', 'Tu búsqueda guardada tenía un filtro no válido: '.Arr::first($filterErrors)[0].' Busca de nuevo para ver los vehículos disponibles.');
        }

        return Inertia::render('Home', [
            'filters' => array_merge(
                ['pickup_location' => 'Limache', 'start_date' => $calendar['earliestPickup'], 'end_date' => $calendar['earliestPickup'], 'start_time' => '', 'end_time' => ''],
                // Malformed UTF-8 can't be JSON-encoded into the page props, so it falls back to the defaults beside its error.
                array_filter(Arr::only($request->query(), $period), fn (mixed $value): bool => is_string($value) && mb_check_encoding($value, 'UTF-8')),
            ),
            ...$calendar,
        ]);
    }

    public function index(Request $request): Response|RedirectResponse
    {
        ReservationRequestController::abortIfPeriodExpired($request);
        // A redirected bookmark keeps the referrer of the page that linked it, so its errors are sent back to the home form instead.
        if ($request->boolean('bookmark')) {
            $request->headers->set('referer', route('home', Arr::except($request->query(), 'bookmark')));
        }
        $calendar = $this->businessCalendar();
        $today = $calendar['today'];
        $startDateInput = $request->input('start_date');
        $endDateMinimum = validator(['start_date' => $startDateInput], ['start_date' => 'date_format:Y-m-d'])->passes() ? $startDateInput : $today;
        $filters = array_merge([
            'pickup_location' => 'Limache', 'start_date' => $calendar['earliestPickup'], 'end_date' => $calendar['earliestPickup'], 'start_time' => '', 'end_time' => '',
            'transmission' => '', 'category' => '', 'min_price' => '', 'max_price' => '',
        ], $request->validate([
            'pickup_location' => ['nullable', Rule::in(['Limache'])],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$endDateMinimum],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'transmission' => ['nullable', 'string', 'encoding:UTF-8', 'max:50'],
            'category' => ['nullable', 'string', 'encoding:UTF-8', 'max:120'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0', ...($request->filled('min_price') ? ['gte:min_price'] : [])],
        ], [
            'end_date.after_or_equal' => 'La devolución no puede ser anterior al retiro.',
            '*.date_format' => 'Selecciona una fecha válida.',
            '*.encoding' => 'Este campo contiene caracteres no válidos.',
            'pickup_location.in' => 'El lugar de retiro disponible es Limache.',
            'min_price.numeric' => 'Ingresa un precio mínimo válido.',
            'min_price.min' => 'El precio mínimo no puede ser negativo.',
            'max_price.numeric' => 'Ingresa un precio máximo válido.',
            'max_price.min' => 'El precio máximo no puede ser negativo.',
            'max_price.gte' => 'El precio máximo debe ser igual o superior al precio mínimo.',
        ]));
        $filters['start_date'] = $filters['start_date'] ?: $calendar['earliestPickup'];
        $filters['end_date'] = $filters['end_date'] ?: $filters['start_date'];
        $filters['pickup_location'] = $filters['pickup_location'] ?: 'Limache';
        $hasSearched = $request->filled('start_date') && $request->filled('end_date');
        if ($hasSearched) {
            $period = RentalPeriod::validate($filters);
            $request->session()->put('catalog.period', $period);
        } else {
            $request->session()->forget('catalog.period');
        }
        $vehicles = Vehicle::query()->when(! $hasSearched, fn ($query) => $query->whereRaw('1 = 0'))
            ->availableBetween($filters['start_date'], $filters['end_date'], $filters['start_time'] ?: null)
            ->with(['vehicleVersion.vehicleModel.brand', 'vehicleVersion.vehicleModel.vehicleCategory'])
            ->when($filters['transmission'], fn ($query, $value) => $query->whereHas('vehicleVersion', fn ($query) => $query->where('transmission', $value)))
            ->when($filters['category'], fn ($query, $value) => $query->whereHas('vehicleVersion.vehicleModel.vehicleCategory', fn ($query) => $query->where('name', $value)))
            ->when(filled($filters['min_price']), fn ($query) => $query->where('daily_rate', '>=', $filters['min_price']))
            ->when(filled($filters['max_price']), fn ($query) => $query->where('daily_rate', '<=', $filters['max_price']))
            ->orderByDesc('id')->paginate(9)->appends($filters);
        // Results can shrink while a request link is open, leaving its page empty; the reflash keeps the notice that sent the user back.
        if ($hasSearched && $vehicles->currentPage() > $vehicles->lastPage()) {
            $request->session()->reflash();

            return redirect()->to($vehicles->url($vehicles->lastPage()));
        }
        $resultsQuery = array_filter(Arr::only($filters, ReservationRequestController::RESULTS_FILTERS), 'filled') + ['page' => $vehicles->currentPage()];
        $vehicles->through(fn (Vehicle $vehicle): array => $this->serializeVehicle($vehicle) + [
            'request_url' => URL::temporarySignedRoute('rental.request', now()->addHours(2), [
                'vehicle' => $vehicle->id, 'start_date' => $filters['start_date'], 'end_date' => $filters['end_date'],
                'start_time' => $filters['start_time'], 'end_time' => $filters['end_time'],
            ] + $resultsQuery),
        ]);

        return Inertia::render('Vehicles', [
            'vehicles' => $vehicles,
            'filters' => $filters, ...$calendar,
            'hasSearched' => $hasSearched,
            'fleet' => $hasSearched ? [] : $this->fleetByCategory(),
            'filterOptions' => [
                'transmissions' => DB::table('vehicle_versions')->join('vehicles', 'vehicles.vehicle_version_id', '=', 'vehicle_versions.id')
                    ->where('vehicles.is_active', true)->distinct()->orderBy('transmission')->pluck('transmission'),
                'categories' => DB::table('vehicle_categories')->join('vehicle_models', 'vehicle_models.vehicle_category_id', '=', 'vehicle_categories.id')
                    ->join('vehicle_versions', 'vehicle_versions.vehicle_model_id', '=', 'vehicle_models.id')
                    ->join('vehicles', 'vehicles.vehicle_version_id', '=', 'vehicle_versions.id')
                    ->where('vehicles.is_active', true)->distinct()->orderBy('vehicle_categories.name')->pluck('vehicle_categories.name'),
            ],
        ]);
    }

    public function requestRental(Request $request, Vehicle $vehicle): Response|RedirectResponse
    {
        if (! $request->query('signature')) {
            abort_unless($vehicle->is_active, 404);
            $period = $request->session()->get('catalog.period');

            if (! $period || $period['start_date'] < now(config('app.business_timezone'))->toDateString()) {
                return redirect()->route('home')->with('notice', 'Elige las fechas y horas de retiro y devolución antes de solicitar un vehículo.');
            }

            return redirect()->to(URL::temporarySignedRoute('rental.request', now()->addHours(2), [
                'vehicle' => $vehicle->id, ...$period,
            ]));
        }

        $period = ReservationRequestController::selectedPeriod($request);

        if (! ReservationRequestController::isAvailable($vehicle, $period)) {
            return ReservationRequestController::backToCatalog($request, $period);
        }

        $vehicle->load(['vehicleVersion.vehicleModel.brand', 'vehicleVersion.vehicleModel.vehicleCategory']);

        return Inertia::render('RequestRental', [
            'id' => $vehicle->id, 'vehicle' => $this->serializeVehicle($vehicle), 'period' => $period,
            'submitUrl' => $request->fullUrl(), 'resultsUrl' => ReservationRequestController::catalogUrl($request, $period),
            'days' => max(1, (int) Carbon::parse($period['start_date'])->diffInDays(Carbon::parse($period['end_date']))),
        ]);
    }

    /**
     * Today, the first date with a pickup slot left and the current time, all in the business timezone.
     *
     * @return array{today: string, earliestPickup: string, businessTime: string}
     */
    private function businessCalendar(): array
    {
        $now = now(config('app.business_timezone'));

        return [
            'today' => $now->toDateString(),
            'earliestPickup' => RentalPeriod::nextPickupDate($now) ?? $now->toDateString(),
            'businessTime' => $now->format('H:i'),
        ];
    }

    /**
     * Active fleet grouped by category, one entry per version priced from its cheapest unit.
     *
     * @return list<array{categoria: string, vehiculos: list<array<string, mixed>>}>
     */
    private function fleetByCategory(): array
    {
        return Vehicle::query()->where('is_active', true)
            ->with(['vehicleVersion.vehicleModel.brand', 'vehicleVersion.vehicleModel.vehicleCategory'])
            ->orderBy('daily_rate')->orderBy('id')->get()
            ->unique('vehicle_version_id')
            ->groupBy(fn (Vehicle $vehicle): string => $vehicle->vehicleVersion?->vehicleModel?->vehicleCategory?->name ?? 'Otros')
            ->sortKeys()
            ->map(fn (Collection $vehicles, string $category): array => [
                'categoria' => $category,
                'vehiculos' => $vehicles->map(fn (Vehicle $vehicle): array => Arr::only($this->serializeVehicle($vehicle), ['id', 'marca', 'modelo', 'transmision', 'combustible', 'pasajeros', 'maletas', 'precio', 'imagen'])
                    + ['version' => $vehicle->vehicleVersion?->name])->values()->all(),
            ])
            ->values()->all();
    }

    private function serializeVehicle(Vehicle $vehicle): array
    {
        $version = $vehicle->vehicleVersion;
        $model = $version?->vehicleModel;

        return [
            'id' => $vehicle->id, 'marca' => $model?->brand?->name, 'modelo' => $model?->name,
            'tipo' => $model?->vehicleCategory?->name, 'categoria' => $model?->vehicleCategory?->name,
            'anio' => $vehicle->year, 'combustible' => $version?->fuel_type, 'transmision' => $version?->transmission,
            'pasajeros' => $version?->passenger_capacity, 'precio' => (float) $vehicle->daily_rate,
            'maletas' => $version?->luggage_capacity,
            'imagen' => $vehicle->image ? Storage::disk('public')->url($vehicle->image) : null,
        ];
    }
}
