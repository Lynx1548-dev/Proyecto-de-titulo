<?php

namespace Tests\Feature;

use App\Filament\Pages\StatisticalReports;
use App\Filament\Resources\Maintenances\Pages\ListMaintenances;
use App\Filament\Resources\Maintenances\Pages\MaintenanceHistory;
use App\Filament\Resources\Rentals\Pages\ListRentals;
use App\Filament\Resources\Rentals\Pages\RentalHistory;
use App\Filament\Resources\ReservationRequests\Pages\ListReservationRequests;
use App\Filament\Resources\ReservationRequests\Pages\ReservationRequestHistory;
use App\Filament\Resources\ReservationRequests\Pages\ViewReservationRequest;
use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Widgets\Reports\CategoryRentalsChart;
use App\Filament\Widgets\Reports\VehicleRentalsChart;
use App\Mail\RentalCancelledMail;
use App\Mail\RentalCustomerCancellationMail;
use App\Mail\RentalStartedMail;
use App\Mail\ReservationRequestStatusMail;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use App\Services\MonthlyRentalReport;
use App\Services\RentalWorkflow;
use App\Services\VehicleMaintenance;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Livewire\DatabaseNotifications;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\SentMessage;
use Tests\TestCase;

class VehicleCatalogTest extends TestCase
{
    // The second-connection test needs committed fixtures, not a wrapping transaction.
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 1)->setTime(12, 0));
    }

    protected function tearDown(): void
    {
        if (Schema::hasColumn('reservation_requests', 'resolution_source')) {
            ReservationRequest::query()->where('resolution_source', 'automatic_timeout')->delete();
        }

        parent::tearDown();
    }

    public function test_home_reads_active_vehicles_and_filter_options_from_database(): void
    {
        $vehicle = $this->vehicle('SUV', 'Automática');
        $this->vehicle('Hatchback', 'Manual', false);
        $this->get('/')->assertOk()->assertSee('<html lang="es">', false)->assertSee('<title inertia>Rentacar</title>', false)
            ->assertInertia(fn (Assert $page) => $page->component('Home')->missing('vehicles'));
        $this->get('/vehiculos')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Vehicles')->where('hasSearched', false)->has('vehicles.data', 0));
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Vehicles')
            ->has('vehicles.data', 1)->where('vehicles.data.0.id', $vehicle->id)->where('vehicles.data.0.marca', 'Toyota')
            ->where('vehicles.data.0.tipo', 'SUV')->where('vehicles.data.0.precio', 45000)->where('vehicles.data.0.imagen', null)
            ->where('filterOptions.categories', ['SUV'])->where('filterOptions.transmissions', ['Automática']));
    }

    public function test_help_page_is_public(): void
    {
        $this->get(route('help'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Help'));
    }

    public function test_transmission_and_category_filters_work_together(): void
    {
        $vehicle = $this->vehicle('SUV', 'Automática');
        $this->vehicle('SUV', 'Manual');
        $this->vehicle('Hatchback', 'Automática');
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&transmission=Automática&category=SUV')->assertInertia(fn (Assert $page) => $page
            ->has('vehicles.data', 1)->where('vehicles.data.0.id', $vehicle->id)->where('filters.category', 'SUV'));
        $this->get('/vehiculos?category=Van')->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 0));
    }

    public function test_catalog_filters_daily_rates_with_inclusive_optional_price_bounds(): void
    {
        $below = $this->vehicle();
        $below->update(['daily_rate' => 29999]);
        $minimum = $this->vehicle();
        $minimum->update(['daily_rate' => 30000]);
        $maximum = $this->vehicle();
        $maximum->update(['daily_rate' => 45000]);
        $above = $this->vehicle();
        $above->update(['daily_rate' => 45001]);

        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&min_price=30000&max_price=45000')
            ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 2)
                ->where('vehicles.data.0.id', $maximum->id)
                ->where('vehicles.data.1.id', $minimum->id)
                ->where('filters.min_price', '30000')
                ->where('filters.max_price', '45000'));
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&max_price=29999')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1)->where('vehicles.data.0.id', $below->id));
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&min_price=45001')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1)->where('vehicles.data.0.id', $above->id));
    }

    public function test_catalog_rejects_invalid_price_ranges(): void
    {
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&min_price=45000&max_price=30000')
            ->assertSessionHasErrors('max_price');
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&min_price=-1')
            ->assertSessionHasErrors('min_price');
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&max_price=nope')
            ->assertSessionHasErrors('max_price');
    }

    public function test_catalog_paginates_nine_vehicles_in_stable_order_and_returns_only_public_fields(): void
    {
        $vehicles = collect(range(1, 11))->map(fn (): Vehicle => $this->vehicle());
        $expectedIds = $vehicles->reverse()->pluck('id')->values()->all();
        $publicFields = [
            'id', 'marca', 'modelo', 'tipo', 'categoria', 'anio', 'combustible', 'transmision',
            'pasajeros', 'precio', 'maletas', 'imagen', 'request_url',
        ];
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('vehicles.data', 9)->where('vehicles.total', 11)->where('vehicles.per_page', 9)->where('vehicles.current_page', 1)
            ->where('vehicles.data', fn (Collection $vehicles): bool => $vehicles->pluck('id')->all() === array_slice($expectedIds, 0, 9))
            ->where('vehicles.data.0', fn (Collection $vehicle): bool => $vehicle->keys()->all() === $publicFields));
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&page=2')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('vehicles.data', 2)->where('vehicles.current_page', 2)
            ->where('vehicles.data', fn (Collection $vehicles): bool => $vehicles->pluck('id')->all() === array_slice($expectedIds, 9)));
    }

    public function test_catalog_pagination_preserves_dates_and_vehicle_filters(): void
    {
        for ($index = 0; $index < 10; $index++) {
            $this->vehicle('SUV', 'Automática');
        }
        $this->vehicle('SUV', 'Manual');

        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00&transmission=Autom%C3%A1tica&category=SUV&min_price=30000&max_price=45000&page=2')
            ->assertOk()->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1)
            ->where('vehicles.total', 10)->where('vehicles.current_page', 2)
            ->where('filters.start_date', '2026-10-02')->where('filters.end_date', '2026-10-06')
            ->where('filters.transmission', 'Automática')->where('filters.category', 'SUV')
            ->where('filters.min_price', '30000')->where('filters.max_price', '45000')
            ->where('vehicles.links', function (Collection $links): bool {
                $urls = $links->pluck('url')->filter();

                return $urls->isNotEmpty() && $urls->every(function (string $url): bool {
                    parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);

                    return ($query['start_date'] ?? null) === '2026-10-02'
                        && ($query['end_date'] ?? null) === '2026-10-06'
                        && ($query['start_time'] ?? null) === '09:00'
                        && ($query['end_time'] ?? null) === '18:00'
                        && ($query['transmission'] ?? null) === 'Automática'
                        && ($query['category'] ?? null) === 'SUV'
                        && ($query['min_price'] ?? null) === '30000'
                        && ($query['max_price'] ?? null) === '45000';
                });
            }));
    }

    public function test_catalog_uses_a_bounded_query_count_for_eager_loaded_vehicle_data(): void
    {
        for ($index = 0; $index < 10; $index++) {
            $this->vehicle();
        }
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00')->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 9));

        $this->assertLessThanOrEqual(8, count($queries));
    }

    public function test_overlapping_reserved_and_active_rentals_block_vehicles(): void
    {
        foreach (['reserved', 'active', 'completed', 'cancelled'] as $status) {
            $vehicle = $this->vehicle();
            $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => $status]);
        }
        $available = $this->vehicle();
        $this->rental(['vehicle_id' => $available->id, 'start_date' => '2026-10-06', 'end_date' => '2026-10-07', 'status' => 'reserved']);
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-05&start_time=09:00&end_time=18:00')->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 3));
    }

    public function test_maintenance_blocks_from_scheduled_date_and_until_explicit_completion(): void
    {
        $scheduled = $this->vehicle();
        $this->maintenance(['vehicle_id' => $scheduled->id, 'status' => 'scheduled', 'due_on' => '2026-10-05']);
        $ongoingWithEstimate = $this->vehicle();
        $this->maintenance(['vehicle_id' => $ongoingWithEstimate->id, 'status' => 'in_progress', 'blocked_from' => '2026-10-01 12:00:00', 'blocked_until' => '2026-10-02 12:00:00']);
        $ongoingWithoutEstimate = $this->vehicle();
        $this->maintenance(['vehicle_id' => $ongoingWithoutEstimate->id, 'status' => 'in_progress']);
        $completed = $this->vehicle();
        $this->maintenance(['vehicle_id' => $completed->id, 'status' => 'completed', 'due_on' => '2026-10-05']);
        $cancelled = $this->vehicle();
        $this->maintenance(['vehicle_id' => $cancelled->id, 'status' => 'cancelled', 'due_on' => '2026-10-05']);

        $this->assertTrue(Vehicle::query()->whereKey($scheduled->id)->availableBetween('2026-10-04', '2026-10-04')->exists());
        $this->assertFalse(Vehicle::query()->whereKey($scheduled->id)->availableBetween('2026-10-04', '2026-10-05')->exists());
        $this->assertFalse(Vehicle::query()->whereKey($scheduled->id)->availableBetween('2026-10-06', '2026-10-07')->exists());
        $this->assertFalse(Vehicle::query()->whereKey($ongoingWithEstimate->id)->availableBetween('2026-10-10', '2026-10-12')->exists());
        $this->assertFalse(Vehicle::query()->whereKey($ongoingWithoutEstimate->id)->availableBetween('2026-10-10', '2026-10-12')->exists());
        $this->assertTrue(Vehicle::query()->whereKey($completed->id)->availableBetween('2026-10-10', '2026-10-12')->exists());
        $this->assertTrue(Vehicle::query()->whereKey($cancelled->id)->availableBetween('2026-10-10', '2026-10-12')->exists());
    }

    public function test_reactivating_a_vehicle_during_maintenance_does_not_show_it_in_home(): void
    {
        $vehicle = $this->vehicle(active: false);
        $maintenance = $this->maintenance(['vehicle_id' => $vehicle->id, 'status' => 'in_progress']);
        $catalogUrl = '/vehiculos?start_date=2026-10-13&end_date=2026-10-14&start_time=09:00&end_time=18:00';
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['is_disabled' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($vehicle->fresh()->is_active);
        $this->assertSame('in_progress', $maintenance->fresh()->status);
        $this->get($catalogUrl)->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 0));

        $maintenance->update(['status' => 'completed', 'completed_at' => now()]);
        $this->get($catalogUrl)->assertInertia(fn (Assert $page) => $page
            ->has('vehicles.data', 1)
            ->where('vehicles.data.0.id', $vehicle->id));
    }

    public function test_catalog_uses_chilean_date_around_midnight_and_daylight_saving_changes(): void
    {
        foreach ([
            ['2026-04-05 02:59:00 UTC', '2026-04-04', true],
            ['2026-04-05 04:00:00 UTC', '2026-04-05', false],
            ['2026-09-06 03:59:00 UTC', '2026-09-05', true],
            ['2026-09-06 04:00:00 UTC', '2026-09-06', false],
        ] as [$instant, $today, $pickupHasPassed]) {
            $this->travelTo(Carbon::parse($instant));
            $monday = Carbon::parse($today)->next(Carbon::MONDAY)->toDateString();
            $this->get('/')->assertInertia(fn (Assert $page) => $page->where('today', $today)->where('earliestPickup', $monday)
                ->where('filters.start_date', $monday)->where('filters.end_date', $monday));
            $period = '/vehiculos?start_date='.$today.'&end_date='.$today.'&start_time=09:00&end_time=14:00';
            if ($pickupHasPassed) {
                $this->get($period)->assertRedirect(route('home'))->assertSessionHas('notice')->assertSessionHasNoErrors();
            } else {
                $this->get($period)->assertSessionHasErrors(['start_time' => 'No se permiten retiros los domingos.']);
            }
            $yesterday = Carbon::parse($today)->subDay()->toDateString();
            $this->get('/vehiculos?start_date='.$yesterday.'&end_date='.$yesterday)->assertRedirect(route('home'))->assertSessionHas('notice')->assertSessionHasNoErrors();
        }

        // After Thursday's closing the default skips the two national holidays and Sunday.
        $this->travelTo(Carbon::parse('2026-09-17 18:00', config('app.business_timezone')));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('earliestPickup', '2026-09-21')->where('businessTime', '18:00'));
        $this->travelTo(Carbon::parse('2026-09-17 17:59', config('app.business_timezone')));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('earliestPickup', '2026-09-17'));
    }

    public function test_invalid_dates_are_rejected(): void
    {
        $this->get('/vehiculos?start_date=2026-09-30&end_date=2026-10-01')->assertRedirect(route('home'))->assertSessionHas('notice')->assertSessionHasNoErrors();
        $this->get('/vehiculos?start_date=2026-10-05&end_date=2026-10-04')->assertSessionHasErrors('end_date');
        $this->get('/vehiculos?end_date=not-a-date')->assertSessionHasErrors('end_date');
        $this->get('/vehiculos?start_date=2026-10-05&end_date=2026-10-05')->assertSessionDoesntHaveErrors(['start_date', 'end_date']);
        $this->get('/vehiculos?start_date[]=2026-10-02&end_date=2026-09-30')->assertSessionHasErrors(['start_date', 'end_date']);
        $this->get('/vehiculos?start_date=2026-10-0%002&end_date=2026-10-03')->assertSessionHasErrors('start_date')->assertSessionDoesntHaveErrors('end_date');
        $this->get('/vehiculos?end_date=2026-10-0%003')->assertSessionHasErrors('end_date');
        $this->get('/vehiculos?start_date=2026-11-31&end_date=2026-11-30')->assertSessionHasErrors('start_date')->assertSessionDoesntHaveErrors('end_date');
    }

    #[TestWith(['abc'])]
    #[TestWith(['+1'])]
    #[TestWith(['9223372036854775808'])]
    public function test_request_routes_return_404_for_malformed_vehicle_ids(string $vehicleId): void
    {
        $this->get('/solicitud/'.$vehicleId)->assertNotFound();
        $this->post('/solicitud/'.$vehicleId, $this->contact())->assertNotFound();
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_request_page_accepts_the_largest_bigint_vehicle_id(): void
    {
        $this->vehicle()->forceFill(['id' => PHP_INT_MAX])->save();

        $this->get($this->requestUrl(PHP_INT_MAX))->assertOk();
    }

    public function test_request_page_uses_the_real_catalog_vehicle(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('RequestRental')->where('vehicle.id', $vehicle->id)
            ->where('period.start_date', '2026-10-02')->where('period.end_date', '2026-10-06')->where('period.start_time', '13:00')->where('period.end_time', '18:00')->where('days', 4));
        $vehicle->update(['is_active' => false]);
        $this->get($url)->assertRedirect()->assertSessionHas('notice');
        $this->get('/solicitud/'.$vehicle->id)->assertNotFound();
        $this->get($this->requestUrl(9999))->assertNotFound();
    }

    public function test_submissions_keep_the_signed_period_and_store_pending_requests_once(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $contact = $this->contact() + ['start_date' => '2026-12-01', 'end_date' => '2026-12-10', 'status' => 'approved'];
        $duplicateContact = $contact;
        $duplicateContact['nombre'] = 'Carlos';
        $duplicateContact['apellido'] = 'Soto';
        $duplicateContact['correo'] = 'carlos@example.com';
        $duplicateContact['telefono'] = '+56 9 9876 5432';
        $duplicateContact['direccion'] = 'Otra dirección';
        $confirmation = 'Solicitud recibida. Nuestro equipo la revisará y se pondrá en contacto contigo.';

        $this->post($url, $contact)->assertRedirect()->assertSessionHas('success', $confirmation);
        $this->post($url, $duplicateContact)->assertRedirect()->assertSessionHas('success', $confirmation);

        $this->assertDatabaseCount('reservation_requests', 1);
        $this->assertDatabaseHas('reservation_requests', [
            'vehicle_id' => $vehicle->id, 'contact_first_name' => 'Ana', 'contact_last_name' => 'Pérez',
            'contact_email' => 'ana@example.com', 'contact_phone' => '+56 9 1234 5678',
            'contact_rut' => '123456785', 'start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00', 'status' => 'pending',
            'resolved_by_user_id' => null, 'resolved_at' => null,
            'contact_address' => 'Av. República 123, Limache',
        ]);
    }

    public function test_new_request_email_is_queued_once_to_the_contact_with_request_details(): void
    {
        $vehicle = $this->vehicle();
        Mail::fake();

        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();
        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();

        Mail::assertQueued(ReservationRequestStatusMail::class, 1);
        Mail::assertQueued(ReservationRequestStatusMail::class, function (ReservationRequestStatusMail $mail) use ($vehicle): bool {
            $mail->assertTo('ana@example.com');
            $mail->assertHasSubject('Solicitud de arriendo recibida');
            $mail->assertSeeInText('Solicitud recibida');
            $mail->assertSeeInText($vehicle->license_plate);
            $mail->assertSeeInText('02/10/2026');
            $mail->assertSeeInText("Saludos,\nRentacar");

            return $mail->event === ReservationRequestStatusMail::RECEIVED;
        });
    }

    #[TestWith(['[pago](https://evil.example/pago)'])]
    #[TestWith(['<https://evil.example/pago>'])]
    #[TestWith(['Ana https://evil.example'])]
    public function test_names_with_link_syntax_are_rejected_before_storing_or_mailing(string $name): void
    {
        $vehicle = $this->vehicle();
        Mail::fake();

        $this->post($this->requestUrl($vehicle->id), array_replace($this->contact(), ['nombre' => $name, 'apellido' => $name]))->assertSessionHasErrors([
            'nombre' => 'El nombre solo puede contener letras, espacios, puntos, apóstrofos y guiones.',
            'apellido' => 'El apellido solo puede contener letras, espacios, puntos, apóstrofos y guiones.',
        ]);

        $this->assertDatabaseCount('reservation_requests', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_names_with_accents_spaces_periods_apostrophes_and_hyphens_are_accepted(): void
    {
        $vehicle = $this->vehicle();

        $this->post($this->requestUrl($vehicle->id), array_replace($this->contact(), ['nombre' => "María Jose\u{301}", 'apellido' => "Pérez-López O’Higgins D'Arcy Jr."]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('reservation_requests', ['contact_first_name' => "María Jose\u{301}", 'contact_last_name' => "Pérez-López O’Higgins D'Arcy Jr."]);
    }

    #[TestWith([ReservationRequestStatusMail::RECEIVED])]
    #[TestWith([ReservationRequestStatusMail::APPROVED])]
    #[TestWith([ReservationRequestStatusMail::REJECTED])]
    public function test_stored_names_with_link_syntax_render_as_literal_text_in_status_emails(string $event): void
    {
        $request = $this->pendingRequest();
        $request->update(['contact_first_name' => '[pago](https://evil.example/pago) <b>x</b> *y* &copy;']);
        $mail = new ReservationRequestStatusMail($request, $event);

        $mail->assertSeeInHtml('Hola [pago](https://evil.example/pago) &lt;b&gt;x&lt;/b&gt; *y* &amp;copy;', false);
        $mail->assertDontSeeInHtml('href="https://evil.example', false);
        $mail->assertSeeInText('Hola [pago](https://evil.example/pago) <b>x</b> *y* &copy;');
    }

    public function test_rejection_reasons_with_link_syntax_render_as_literal_text_in_the_email(): void
    {
        $request = $this->pendingRequest();
        app(RentalWorkflow::class)->reject($request, User::factory()->create()->id, '[pago](https://evil.example/pago) <b>x</b> *y*');
        $mail = new ReservationRequestStatusMail($request->fresh(), ReservationRequestStatusMail::REJECTED);

        $mail->assertSeeInHtml('[pago](https://evil.example/pago) &lt;b&gt;x&lt;/b&gt; *y*', false);
        $mail->assertDontSeeInHtml('href="https://evil.example', false);
        $mail->assertSeeInText('[pago](https://evil.example/pago) <b>x</b> *y*');
    }

    #[TestWith([RentalStartedMail::class])]
    #[TestWith([RentalCancelledMail::class])]
    #[TestWith([RentalCustomerCancellationMail::class])]
    public function test_customer_names_with_link_syntax_render_as_literal_text_in_rental_emails(string $mailClass): void
    {
        $customer = Customer::create(['rut' => '111111111', 'first_name' => '[pago](https://evil.example/pago) <b>x</b> *y*', 'last_name' => 'Rojas', 'email' => 'camila@example.com']);
        $rental = $this->rental(['customer_id' => $customer->id, 'vehicle_id' => $this->vehicle()->id, 'status' => 'cancelled', 'start_date' => '2026-10-02', 'end_date' => '2026-10-06']);
        $mail = new $mailClass($rental);

        $mail->assertSeeInHtml('Hola [pago](https://evil.example/pago) &lt;b&gt;x&lt;/b&gt; *y*', false);
        $mail->assertDontSeeInHtml('href="https://evil.example', false);
        $mail->assertSeeInText('Hola [pago](https://evil.example/pago) <b>x</b> *y*');
    }

    public function test_cancellation_reasons_with_link_syntax_render_as_literal_text_in_the_email(): void
    {
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'status' => 'cancelled', 'start_date' => '2026-10-02', 'end_date' => '2026-10-06',
            'cancellation_reason' => '[pago](https://evil.example/pago) <b>x</b> *y*']);
        $mail = new RentalCustomerCancellationMail($rental);

        $mail->assertSeeInHtml('[pago](https://evil.example/pago) &lt;b&gt;x&lt;/b&gt; *y*', false);
        $mail->assertDontSeeInHtml('href="https://evil.example', false);
        $mail->assertSeeInText('[pago](https://evil.example/pago) <b>x</b> *y*');
    }

    public function test_new_request_email_and_staff_alert_are_discarded_when_its_transaction_rolls_back(): void
    {
        $vehicle = $this->vehicle();
        $administrator = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        DB::beginTransaction();

        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();
        $this->assertSame(1, $administrator->notifications()->count());
        DB::rollBack();

        $this->assertDatabaseCount('reservation_requests', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_duplicate_acknowledgements_preserve_contacts_and_the_local_mail_capture_has_positive_controls(): void
    {
        config(['queue.default' => 'database', 'mail.default' => 'array']);
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $confirmation = 'Solicitud recibida. Nuestro equipo la revisará y se pondrá en contacto contigo.';
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $recipient = fn (SentMessage $message): string => $message->getEnvelope()->getRecipients()[0]->getAddress();

        $this->post($url, $this->contact())->assertRedirect()->assertSessionHas('success', $confirmation);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame(['ana@example.com'], $transport->messages()->map($recipient)->all());
        $this->assertDatabaseCount('jobs', 0);

        $duplicate = array_replace($this->contact(), ['correo' => 'observador@example.test', 'telefono' => '+56 9 0000 0000']);
        $this->post($url, $duplicate)->assertRedirect()->assertSessionHas('success', $confirmation);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('reservation_requests', 1);
        $this->assertDatabaseHas('reservation_requests', ['vehicle_id' => $vehicle->id, 'contact_email' => 'ana@example.com', 'contact_phone' => '+56 9 1234 5678']);
        $this->assertSame(['ana@example.com'], $transport->messages()->map($recipient)->all());

        $controlVehicle = $this->vehicle();
        $this->post($this->requestUrl($controlVehicle->id), $duplicate)->assertRedirect()->assertSessionHas('success', $confirmation);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame(['ana@example.com', 'observador@example.test'], $transport->messages()->map($recipient)->all());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_new_requests_notify_active_staff_once_without_a_queue_worker_or_exposing_contact_data(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        $vehicle = $this->vehicle();
        $administrator = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $inactiveEmployee = User::factory()->create(['role' => 'employee', 'is_active' => false]);

        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();
        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();

        $request = ReservationRequest::firstOrFail();
        $this->assertSame(1, $administrator->notifications()->count());
        $this->assertSame(1, $employee->notifications()->count());
        $this->assertSame(0, $inactiveEmployee->notifications()->count());
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame(ReservationRequestStatusMail::class, json_decode(DB::table('jobs')->value('payload'), true)['displayName']);

        foreach ([$administrator, $employee] as $recipient) {
            $notification = $recipient->notifications()->firstOrFail();
            $this->assertSame('filament', $notification->data['format']);
            $this->assertSame('Nueva solicitud de arriendo', $notification->data['title']);
            $this->assertStringContainsString($vehicle->license_plate, $notification->data['body']);
            $this->assertStringNotContainsString('ana@example.com', $notification->data['body']);
            $this->assertSame(
                ReservationRequestResource::getUrl('view', ['record' => $request]),
                $notification->data['actions'][0]['url'],
            );
        }
    }

    public function test_request_submissions_remain_rate_limited(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post($url, $this->contact())->assertRedirect();
        }

        $this->post($url, $this->contact())->assertTooManyRequests();
        $this->assertDatabaseCount('reservation_requests', 1);
    }

    public function test_searches_bookmarked_on_the_home_page_open_in_the_catalog(): void
    {
        $query = ['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00'];

        $this->get(route('home', $query))->assertRedirect(route('vehicles', $query + ['bookmark' => 1]));
    }

    public function test_invalid_bookmarked_searches_stop_on_the_home_page_with_their_error(): void
    {
        $query = ['start_date' => '2026-10-06', 'end_date' => '2026-10-02', 'start_time' => '13:00', 'end_time' => '18:00'];

        $catalog = $this->assertRedirectsTo($this->get(route('home', $query)), '/vehiculos', $query);
        $home = $this->assertRedirectsTo($this->get($catalog), '/', $query);
        $this->get($home)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Home')
            ->has('errors.end_date')->where('filters.start_date', '2026-10-06')->where('filters.end_date', '2026-10-02'));
    }

    public function test_invalid_bookmarked_searches_linked_from_another_page_still_return_to_the_home_form(): void
    {
        $query = ['start_date' => '2026-10-06', 'end_date' => '2026-10-02', 'start_time' => '13:00', 'end_time' => '18:00'];
        $this->withHeader('Referer', route('help'));

        $catalog = $this->assertRedirectsTo($this->get(route('home', $query)), '/vehiculos', $query);
        // Another tab's search in the same session keeps its own return while the bookmark redirect is pending.
        $this->get(route('vehicles', ['min_price' => '55000', 'max_price' => '40000']))->assertRedirect(route('help'));
        $home = $this->assertRedirectsTo($this->get($catalog), '/', $query);
        $this->assertStringNotContainsString('bookmark', $home);
    }

    public function test_bookmarked_searches_with_malformed_text_reopen_the_home_form_with_default_dates(): void
    {
        $query = ['start_date' => "\xFF", 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00'];

        $this->get(route('home', ['start_date' => "\xFF"]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Home')->where('filters.start_date', '2026-10-01'));
        $catalog = $this->assertRedirectsTo($this->get(route('home', $query)), '/vehiculos', $query);
        $home = $this->assertRedirectsTo($this->get($catalog), '/', $query);
        $this->get($home)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Home')
            ->has('errors.start_date')->where('filters.start_date', '2026-10-01')->where('filters.end_date', '2026-10-06'));
    }

    public function test_bookmarked_searches_with_invalid_filters_keep_their_period_and_explain_the_filter(): void
    {
        $query = ['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00', 'min_price' => '55000', 'max_price' => '40000'];

        $catalog = $this->assertRedirectsTo($this->get(route('home', $query)), '/vehiculos', $query);
        $home = $this->assertRedirectsTo($this->get($catalog), '/', $query);
        $this->get($home)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Home')
            ->where('filters.start_date', '2026-10-02')->where('filters.start_time', '13:00')
            ->where('flash.notice', fn (string $notice): bool => str_contains($notice, 'El precio máximo debe ser igual o superior al precio mínimo.')));
    }

    public function test_pages_past_the_last_result_return_to_the_last_page_with_their_notice(): void
    {
        $this->vehicle();
        $query = ['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00'];
        $notice = 'Este vehículo ya no está disponible.';

        // Flashed by the redirect that sent the user to the now-empty page.
        $response = $this->withSession(['notice' => $notice, '_flash.old' => ['notice']])->get(route('vehicles', $query + ['page' => 2]));
        $lastPage = $this->assertRedirectsTo($response, '/vehiculos', $query + ['page' => '1']);
        $this->get($lastPage)->assertOk()->assertInertia(fn (Assert $page) => $page->where('flash.notice', $notice)
            ->where('vehicles.current_page', 1)->has('vehicles.data', 1));
    }

    public function test_catalog_without_a_search_lists_the_active_fleet_by_category_from_the_cheapest_unit(): void
    {
        $this->vehicle('SUV')->update(['daily_rate' => 52000]);
        $cheapest = $this->vehicle('SUV');
        $citycar = $this->vehicle('Citycar', 'Manual');
        $this->vehicle('Van', 'Manual', false);

        $this->get('/vehiculos')->assertOk()->assertInertia(fn (Assert $page) => $page->where('hasSearched', false)
            ->where('fleet', [
                ['categoria' => 'Citycar', 'vehiculos' => [['id' => $citycar->id, 'marca' => 'Toyota', 'modelo' => 'Modelo Citycar', 'transmision' => 'Manual', 'combustible' => 'Gasolina', 'pasajeros' => 5, 'maletas' => null, 'precio' => 45000, 'imagen' => null, 'version' => 'Manual']]],
                ['categoria' => 'SUV', 'vehiculos' => [['id' => $cheapest->id, 'marca' => 'Toyota', 'modelo' => 'Modelo SUV', 'transmision' => 'Automática', 'combustible' => 'Gasolina', 'pasajeros' => 5, 'maletas' => null, 'precio' => 45000, 'imagen' => null, 'version' => 'Automática']]],
            ]));
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00')->assertInertia(fn (Assert $page) => $page->where('fleet', []));
    }

    public function test_pages_without_a_search_are_not_adjusted(): void
    {
        $this->get(route('vehicles', ['page' => 2]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('hasSearched', false));
    }

    public function test_submitted_requests_return_to_the_results_their_link_came_from(): void
    {
        $this->vehicle();
        $period = ['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00'];
        $filters = ['transmission' => 'Automática', 'category' => 'SUV', 'max_price' => '50000'];
        $requestUrl = $this->get(route('vehicles', $period + $filters))->viewData('page')['props']['vehicles']['data'][0]['request_url'];
        // Another tab searching the same period must not change where this request returns.
        $this->get(route('vehicles', $period + ['category' => 'Citycar']))->assertOk();

        // Signed links sort their parameters, so the query is compared as a set rather than as text.
        $location = $this->post($requestUrl, $this->contact())->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(route('vehicles'), strtok($location, '?'));
        $this->assertEquals($period + $filters + ['page' => '1'], $query);
    }

    public function test_altered_request_links_are_rejected_even_after_expiring(): void
    {
        $vehicle = $this->vehicle();
        $alteredUrl = str_replace('2026-10-06', '2026-10-09', $this->requestUrl($vehicle->id));

        $this->get($alteredUrl)->assertForbidden()->assertSee('Acceso denegado');
        $this->post($alteredUrl, $this->contact())->assertForbidden();
        $this->travel(3)->hours();
        $this->get($alteredUrl)->assertForbidden();
        $this->post($alteredUrl, $this->contact())->assertForbidden();
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_expired_request_links_return_to_the_catalog_with_their_period(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $period = ['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00'];
        $notice = 'El enlace para solicitar el vehículo venció. Elige nuevamente un vehículo del catálogo.';
        $this->travel(3)->hours();

        $this->get($url)->assertRedirect(route('vehicles', $period))->assertSessionHas('notice', $notice);
        $this->post($url, $this->contact())->assertRedirect(route('vehicles', $period))->assertSessionHas('notice', $notice);

        $this->assertDatabaseCount('reservation_requests', 0);
        $this->get(route('vehicles', $period))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('flash.notice', $notice)->where('hasSearched', true)
                ->where('filters.start_date', '2026-10-02')->where('filters.start_time', '13:00')->has('vehicles.data', 1));
    }

    public function test_expired_request_links_with_a_past_pickup_return_to_a_clean_catalog(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $this->travelTo(Carbon::parse('2026-10-02 13:00', config('app.business_timezone')));
        $notice = 'El retiro seleccionado ya pasó. Elige nuevas fechas y horas.';

        $this->get($url)->assertRedirect(route('home'))->assertSessionHas('notice', $notice);
        $this->post($url, $this->contact())->assertRedirect(route('home'))->assertSessionHas('notice', $notice);
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_request_submitted_after_the_session_expired_reloads_its_form(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);

        // Tests skip the CSRF middleware, so the 419 it raises goes straight to the handler.
        $response = TestResponse::fromBaseResponse(app(ExceptionHandler::class)->render(Request::create($url, 'POST', $this->contact()), new TokenMismatchException));

        $response->assertRedirect()->assertSessionHas('notice', 'Tu sesión expiró. Revisa tus datos y vuelve a enviar la solicitud.');
        $formUrl = $response->headers->get('Location');
        $this->get($formUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->component('RequestRental'));
        $this->travel(3)->hours();
        $this->get($formUrl)->assertRedirect(route('vehicles', ['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00']));
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_expired_pickup_returns_to_a_clean_catalog_without_looping(): void
    {
        $this->travelTo(Carbon::parse('2026-10-02 12:00', config('app.business_timezone')));
        $vehicle = $this->vehicle();
        $catalog = '/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=13:00&end_time=18:00';
        $this->get($catalog)->assertOk()->assertSessionHas('catalog.period');
        $url = $this->requestUrl($vehicle->id);
        $this->travelTo(Carbon::parse('2026-10-02 13:00', config('app.business_timezone')));
        $notice = 'El retiro seleccionado ya pasó. Elige nuevas fechas y horas.';

        $this->from($catalog)->get($catalog)->assertRedirect(route('home'))->assertSessionHas('notice', $notice);
        $this->from($catalog)->get($url)->assertRedirect(route('home'))->assertSessionHas('notice', $notice);
        $this->from($url)->post($url, $this->contact())->assertRedirect(route('home'))->assertSessionHas('notice', $notice);

        $this->get(route('home'))->assertOk()->assertSessionMissing('catalog.period')
            ->assertInertia(fn (Assert $page) => $page->component('Home')->where('flash.notice', $notice));
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_invalid_utf8_returns_field_errors_without_losing_the_session(): void
    {
        $vehicle = $this->vehicle();
        $message = 'Este campo contiene caracteres no válidos.';
        $this->withSession(['private_data' => 'kept']);

        $this->get('/vehiculos?transmission=%FF')->assertSessionHasErrors(['transmission' => $message]);
        $this->assertPersistedSessionHasErrors(['transmission']);
        $this->get('/vehiculos?category=%FF')->assertSessionHasErrors(['category' => $message]);
        $this->assertPersistedSessionHasErrors(['category']);

        $this->post($this->requestUrl($vehicle->id), array_replace($this->contact(), ['nombre' => "\xFF", 'apellido' => "\xFF", 'telefono' => "\xFF\xFF\xFF\xFF\xFF\xFF\xFF", 'direccion' => "\xFF"]))
            ->assertSessionHasErrors(['nombre', 'apellido', 'telefono' => $message, 'direccion' => $message]);
        $this->assertPersistedSessionHasErrors(['nombre', 'apellido', 'telefono', 'direccion']);
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_unavailable_vehicle_and_invalid_contact_cannot_create_requests(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $this->post($url, ['correo' => 'invalid', 'rut' => 'invalid'])->assertSessionHasErrors(['nombre', 'apellido', 'rut', 'correo', 'telefono']);
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => 'reserved']);
        $this->post($url, $this->contact())->assertRedirect()->assertSessionHas('notice')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_requests_with_a_wrong_rut_check_digit_are_rejected_and_k_is_accepted(): void
    {
        $url = $this->requestUrl($this->vehicle()->id);
        $this->post($url, ['rut' => '12.345.678-9'] + $this->contact())->assertSessionHasErrors(['rut' => 'El dígito verificador del RUT no es válido.']);
        $this->assertDatabaseCount('reservation_requests', 0);
        $this->post($url, ['rut' => '10.000.013-k'] + $this->contact())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reservation_requests', ['contact_rut' => '10000013K']);
    }

    public function test_vehicle_reserved_while_the_form_is_open_returns_the_client_to_the_catalog(): void
    {
        $vehicle = $this->vehicle();

        $this->assertLostVehicleReturnsToCatalog($vehicle, fn () => $this->rental([
            'vehicle_id' => $vehicle->id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-08', 'status' => 'reserved',
        ]));
    }

    public function test_vehicle_deactivated_while_the_form_is_open_returns_the_client_to_the_catalog(): void
    {
        $vehicle = $this->vehicle();

        $this->assertLostVehicleReturnsToCatalog($vehicle, fn () => $vehicle->update(['is_active' => false]));
    }

    public function test_lost_vehicle_returns_to_the_catalog_even_with_invalid_contact(): void
    {
        $vehicle = $this->vehicle();

        $this->assertLostVehicleReturnsToCatalog($vehicle, fn () => $vehicle->update(['is_active' => false]), ['correo' => 'invalid']);
    }

    public function test_vehicle_lost_after_the_first_check_with_invalid_contact_returns_to_the_catalog(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $this->get($url)->assertOk();

        $this->from($url)->post($url, ['correo' => 'invalid'])->assertRedirect($url)->assertSessionHasErrors('correo');
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-08', 'status' => 'reserved']);

        $location = $this->get($url)->assertRedirect()->assertSessionHas('notice')->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertEqualsCanonicalizing(['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00'], $query);
        $this->get($location)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('flash.notice', fn (string $notice): bool => str_contains($notice, 'Elige otro vehículo'))
            ->has('vehicles.data', 0));
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_contact_errors_stay_on_the_form_while_the_vehicle_is_available(): void
    {
        $vehicle = $this->vehicle();

        $this->post($this->requestUrl($vehicle->id), ['correo' => 'invalid'])->assertSessionHasErrors(['nombre', 'correo'])->assertSessionMissing('notice');
    }

    public function test_scheduled_maintenance_blocks_public_requests_and_later_staff_approval(): void
    {
        $submissionVehicle = $this->vehicle();
        $this->maintenance(['vehicle_id' => $submissionVehicle->id, 'status' => 'scheduled', 'due_on' => '2026-10-05']);
        $this->post($this->requestUrl($submissionVehicle->id), $this->contact())->assertRedirect()->assertSessionHas('notice')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservation_requests', 0);

        $request = $this->pendingRequest();
        $this->maintenance(['vehicle_id' => $request->vehicle_id, 'status' => 'scheduled', 'due_on' => '2026-10-05']);
        try {
            app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);
            $this->fail('Approval must fail when a scheduled maintenance overlaps the requested period.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('rentals', 0);
    }

    #[TestWith(['deactivated', 'El vehículo está desactivado.'])]
    #[TestWith(['maintenance', 'El vehículo tiene una mantención en curso o programada dentro del período.'])]
    #[TestWith(['overdue', 'El vehículo tiene una reserva o arriendo atrasado sin resolver.'])]
    #[TestWith(['overlap', 'El vehículo tiene otro arriendo que se superpone con este período.'])]
    public function test_blocked_approval_explains_why_the_vehicle_is_unavailable(string $cause, string $message): void
    {
        $request = $this->pendingRequest();
        match ($cause) {
            'deactivated' => $request->vehicle->update(['is_active' => false]),
            'maintenance' => $this->maintenance(['vehicle_id' => $request->vehicle_id, 'status' => 'scheduled', 'due_on' => '2026-10-05']),
            'overdue' => $this->rental(['vehicle_id' => $request->vehicle_id, 'start_date' => '2026-09-29', 'end_date' => '2026-09-30', 'status' => 'reserved']),
            'overlap' => $this->rental(['vehicle_id' => $request->vehicle_id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-08', 'status' => 'reserved']),
        };
        $rentalCount = Rental::count();

        try {
            app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);
            $this->fail('Approval must fail while the vehicle is unavailable.');
        } catch (ValidationException $exception) {
            $this->assertSame([$message], $exception->errors()['workflow']);
        }

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertSame($rentalCount, Rental::count());
    }

    public function test_requests_can_be_read_in_filament(): void
    {
        $vehicle = $this->vehicle();
        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();
        $reservation = ReservationRequest::firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
        Livewire::test(ListReservationRequests::class)->assertSuccessful()->assertCanSeeTableRecords([$reservation])
            ->assertSee('Pendiente')->assertSee('13:00')->assertSee('18:00')->assertDontSee('13:00:00');
        foreach (['abc', '9223372036854775808'] as $malformedId) {
            $this->get('/admin/reservation-requests/'.$malformedId)->assertNotFound();
        }
        $this->get('/admin/reservation-requests/'.$reservation->id)->assertOk();
        Livewire::test(ViewReservationRequest::class, ['record' => $reservation->id])->assertSuccessful()
            ->assertSee('ana@example.com')->assertSee('02/10/2026')->assertSee('Av. República 123, Limache')
            ->assertSee('Hora de retiro pactada')->assertSee('Hora de devolución pactada')->assertSee('13:00')->assertSee('18:00')->assertDontSee('13:00:00');
    }

    public function test_request_and_rental_lists_find_records_by_a_formatted_rut(): void
    {
        $request = $this->pendingRequest(rut: '123456785');
        $otherRequest = $this->pendingRequest(rut: '111111111');
        $customer = Customer::create(['rut' => '12.345.678-5', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com']);
        $rental = $this->rental(['customer_id' => $customer->id, 'vehicle_id' => $this->vehicle()->id, 'status' => 'reserved', 'start_date' => '2026-10-02', 'end_date' => '2026-10-06']);
        $otherRental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'status' => 'reserved', 'start_date' => '2026-10-02', 'end_date' => '2026-10-06']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        Livewire::test(ListReservationRequests::class)->searchTable('12.345.678-5')
            ->assertCanSeeTableRecords([$request])->assertCanNotSeeTableRecords([$otherRequest]);
        Livewire::test(ListRentals::class)->searchTable('12.345.678-5')
            ->assertCanSeeTableRecords([$rental])->assertCanNotSeeTableRecords([$otherRental]);
    }

    #[TestWith(['-'])]
    #[TestWith(['.'])]
    public function test_request_and_rental_lists_match_nothing_for_a_rut_search_without_digits(string $search): void
    {
        $request = $this->pendingRequest(rut: '123456785');
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'status' => 'reserved', 'start_date' => '2026-10-02', 'end_date' => '2026-10-06']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        Livewire::test(ListReservationRequests::class)->searchTable($search)->assertCanNotSeeTableRecords([$request]);
        Livewire::test(ListRentals::class)->searchTable($search)->assertCanNotSeeTableRecords([$rental]);
    }

    public function test_request_dates_display_chilean_time_but_keep_calendar_dates_unchanged(): void
    {
        $this->travelTo(Carbon::parse('2026-09-06 04:15:00 UTC'));
        $request = $this->pendingRequest('2026-09-06', '2026-09-07');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        Livewire::test(ListReservationRequests::class)->assertSee('06/09/2026 01:15');
        Livewire::test(ViewReservationRequest::class, ['record' => $request->id])
            ->assertSee('06/09/2026 01:15')->assertSee('06/09/2026')->assertSee('07/09/2026');
        $this->assertSame('2026-09-06 04:15:00', $request->fresh()->created_at->toDateTimeString());
    }

    public function test_filament_shows_the_current_estimate_for_the_requested_period(): void
    {
        $request = $this->pendingRequest('2026-10-04', '2026-10-06');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        $this->assertSame(90000.0, $request->estimatedAmount());
        Livewire::test(ListReservationRequests::class)->assertSee('Monto estimado')->assertSee('90.000');

        $request->vehicle->update(['daily_rate' => 50000]);
        $this->assertSame(100000.0, $request->fresh()->estimatedAmount());
        Livewire::test(ViewReservationRequest::class, ['record' => $request->id])->assertSee('Monto estimado')->assertSee('100.000');

        $sameDayRequest = $this->pendingRequest('2026-10-04', '2026-10-04');
        $this->assertSame(45000.0, $sameDayRequest->estimatedAmount());
    }

    public function test_unsigned_request_link_recovers_the_period_selected_on_home(): void
    {
        $vehicle = $this->vehicle();
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00')->assertOk();
        $response = $this->get('/solicitud/'.$vehicle->id.'?start_date=2026-12-01&end_date=2026-12-10')->assertRedirect();
        $this->get($response->headers->get('Location'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('RequestRental')
            ->where('period.start_date', '2026-10-02')->where('period.end_date', '2026-10-06'));
    }

    public function test_unsigned_request_without_selected_dates_returns_to_home(): void
    {
        $vehicle = $this->vehicle();
        $this->get('/solicitud/'.$vehicle->id)->assertRedirect(route('home'))->assertSessionHas('notice');
        $url = $this->requestUrl($vehicle->id);
        $this->get(str_replace('2026-10-06', '2026-10-09', $url))->assertForbidden();
    }

    public function test_approving_today_reserves_until_delivery_is_recorded_and_emails_the_associated_customer(): void
    {
        $request = $this->pendingRequest('2026-10-01', '2026-10-03');
        $customer = Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'cliente-vinculado@example.com']);
        $user = User::factory()->create();
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        Livewire::test(ListReservationRequests::class)->callTableAction('approve', $request)->assertHasNoActionErrors();
        $rental = Rental::firstOrFail();
        $this->assertSame('reserved', $rental->status);
        $this->assertNull($rental->delivered_at);
        $this->assertSame($customer->id, $rental->customer_id);
        $this->assertSame($user->id, $rental->created_by_user_id);
        $this->assertSame('45000.00', $rental->agreed_daily_rate);
        $this->assertSame('13:00:00', $rental->fresh()->getRawOriginal('start_time'));
        $this->assertSame('14:00:00', $rental->fresh()->getRawOriginal('end_time'));
        Livewire::test(ListRentals::class)->assertCanSeeTableRecords([$rental])
            ->assertSee('Hora retiro pactada')->assertSee('Hora devolución pactada')->assertSee('13:00')->assertSee('14:00')->assertDontSee('13:00:00');
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'ReservationRequest', 'subject_id' => $request->id, 'action' => 'updated',
            'actor_id' => $user->id, 'created_at' => now()->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'Rental', 'subject_id' => $rental->id, 'action' => 'created',
            'actor_id' => $user->id, 'created_at' => now()->toDateTimeString(),
        ]);
        Mail::assertNotQueued(RentalStartedMail::class);

        Livewire::test(ListRentals::class)->callTableAction('start', $rental)->assertHasNoActionErrors();

        $this->assertSame('active', $rental->fresh()->status);
        $this->assertNotNull($rental->fresh()->delivered_at);
        $entry = ActivityLog::query()->where('subject_type', 'Rental')->where('subject_id', $rental->id)->where('action', 'updated')->sole();
        $this->assertSame($user->id, $entry->actor_id);
        $this->assertSame(['delivered_at', 'status'], $entry->changed_fields);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        try {
            app(RentalWorkflow::class)->start($rental);
            $this->fail('A delivered rental cannot be started twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
        Mail::assertQueued(RentalStartedMail::class, 1);
        Mail::assertQueued(RentalStartedMail::class, function (RentalStartedMail $mail) use ($rental): bool {
            $mail->assertTo('cliente-vinculado@example.com');
            $mail->assertHasSubject('Entrega del vehículo registrada');
            $mail->assertSeeInText('El personal registró la entrega del vehículo');
            $mail->assertSeeInText($rental->vehicle->license_plate);
            $mail->assertDontSeeInText('pase a retirar');

            return true;
        });
        Livewire::test(ListReservationRequests::class)->assertCanNotSeeTableRecords([$request])->assertSee('No tienes solicitudes pendientes, recarga la página si tienes dudas');
        Livewire::test(ReservationRequestHistory::class)->assertCanSeeTableRecords([$request]);
        Livewire::test(ListRentals::class)->assertCanSeeTableRecords([$rental]);
    }

    public function test_future_approval_creates_a_reservation_and_repeated_approval_is_blocked(): void
    {
        $request = $this->pendingRequest();
        Mail::fake();
        $user = User::factory()->create();
        $workflow = app(RentalWorkflow::class);
        $rental = $workflow->approve($request, $user->id);
        $this->assertSame('reserved', $rental->status);
        $this->assertNull($rental->delivered_at);
        try {
            $workflow->approve($request, $user->id);
            $this->fail('Repeated approval must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
        $this->assertDatabaseCount('rentals', 1);
        $this->assertDatabaseCount('customers', 1);
        Mail::assertQueued(ReservationRequestStatusMail::class, 1);
        Mail::assertQueued(ReservationRequestStatusMail::class, function (ReservationRequestStatusMail $mail): bool {
            $mail->assertTo('ana@example.com');
            $mail->assertHasSubject('Solicitud de arriendo aprobada');
            $mail->assertSeeInText('Solicitud aprobada');

            return $mail->event === ReservationRequestStatusMail::APPROVED;
        });
    }

    public function test_rejection_records_the_reason_and_creates_no_rental(): void
    {
        $request = $this->pendingRequest();
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $this->actingAs($user);
        Livewire::test(ListReservationRequests::class)->callTableAction('reject', $request, ['reason' => 'No disponible'])->assertHasNoActionErrors();
        try {
            app(RentalWorkflow::class)->reject($request, $user->id, 'No disponible');
            $this->fail('Repeated rejection must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame('No disponible', $request->fresh()->rejection_reason);
        $this->assertSame($user->id, $request->fresh()->resolved_by_user_id);
        $this->assertSame('manual', $request->fresh()->resolution_source);
        $entry = ActivityLog::query()->where('subject_type', 'ReservationRequest')->where('subject_id', $request->id)->where('action', 'updated')->sole();
        $this->assertSame($user->id, $entry->actor_id);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        $this->assertContains('rejection_reason', $entry->changed_fields);
        $this->assertStringNotContainsString('No disponible', $entry->toJson());
        $this->assertDatabaseCount('rentals', 0);
        Mail::assertQueued(ReservationRequestStatusMail::class, 1);
        Mail::assertQueued(ReservationRequestStatusMail::class, function (ReservationRequestStatusMail $mail): bool {
            $mail->assertTo('ana@example.com');
            $mail->assertHasSubject('Solicitud de arriendo rechazada');
            $mail->assertSeeInText('No disponible');

            return $mail->event === ReservationRequestStatusMail::REJECTED;
        });
        Livewire::test(ReservationRequestHistory::class)->assertCanSeeTableRecords([$request]);
    }

    public function test_manual_rejection_email_waits_for_the_outer_transaction_to_commit(): void
    {
        $request = $this->pendingRequest();
        $user = User::factory()->create();
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        DB::beginTransaction();
        try {
            app(RentalWorkflow::class)->reject($request, $user->id, 'Vehículo no disponible');

            $this->assertDatabaseHas('reservation_requests', ['id' => $request->id, 'status' => 'rejected', 'resolution_source' => 'manual']);
            $this->assertDatabaseCount('jobs', 0);
            $this->assertCount(0, $transport->messages());
            DB::commit();
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }

        $this->assertDatabaseHas('reservation_requests', ['id' => $request->id, 'status' => 'rejected', 'resolved_by_user_id' => $user->id, 'rejection_reason' => 'Vehículo no disponible']);
        $this->assertDatabaseCount('rentals', 0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertCount(0, $transport->messages());
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1, '--sleep' => 0])->assertExitCode(0);
        $this->assertSame(['ana@example.com'], $transport->messages()->map(fn (SentMessage $message): string => $message->getEnvelope()->getRecipients()[0]->getAddress())->all());
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_rolling_back_manual_rejection_discards_its_state_and_email(): void
    {
        $request = $this->pendingRequest();
        $user = User::factory()->create();
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        DB::beginTransaction();
        try {
            app(RentalWorkflow::class)->reject($request, $user->id, 'Vehículo no disponible');

            $this->assertDatabaseCount('jobs', 0);
        } finally {
            DB::rollBack();
        }

        $this->assertDatabaseHas('reservation_requests', [
            'id' => $request->id, 'status' => 'pending', 'resolved_by_user_id' => null,
            'resolved_at' => null, 'resolution_source' => null, 'rejection_reason' => null,
        ]);
        $this->assertDatabaseCount('rentals', 0);
        $this->assertDatabaseCount('jobs', 0);
        DB::beginTransaction();
        DB::commit();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertCount(0, $transport->messages());
    }

    public function test_approval_email_is_discarded_when_the_transaction_rolls_back(): void
    {
        $request = $this->pendingRequest();
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        DB::beginTransaction();

        app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);
        DB::rollBack();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_time_passing_keeps_pending_requests_pending_without_sending_mail(): void
    {
        $request = $this->pendingRequest('2026-10-02');
        Mail::fake();

        $this->travel(48)->hours();

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertNull($request->fresh()->resolved_at);
        Mail::assertNothingOutgoing();
    }

    public function test_historical_automatic_rejection_remains_visible_in_history(): void
    {
        $request = $this->pendingRequest();
        $request->update([
            'status' => 'rejected',
            'resolved_at' => now()->subDay(),
            'resolution_source' => 'automatic_timeout',
            'rejection_reason' => 'No se ha aprobado su solicitud porque venció el plazo de respuesta.',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        Livewire::test(ReservationRequestHistory::class)->assertCanSeeTableRecords([$request])->assertSee('Automática (plazo)');
        Livewire::test(ViewReservationRequest::class, ['record' => $request->id])
            ->assertSee('No se ha aprobado su solicitud porque venció el plazo de respuesta.');
    }

    public function test_request_with_past_pickup_date_remains_pending_and_cannot_be_approved(): void
    {
        $request = $this->pendingRequest('2026-09-30');
        Mail::fake();

        try {
            app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);
            $this->fail('A request with a past pickup date cannot be approved.');
        } catch (ValidationException $exception) {
            $this->assertSame('El retiro debe ser en el futuro.', $exception->errors()['start_time'][0]);
        }

        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseCount('rentals', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_second_delivery_is_rejected_in_filament_when_the_previous_customer_still_has_the_vehicle(): void
    {
        $this->travelTo(Carbon::parse('2026-10-05 12:00', 'America/Santiago'));
        $firstRequest = $this->pendingRequest('2026-10-05', '2026-10-07');
        $secondRequest = $firstRequest->replicate();
        $secondRequest->fill(['start_date' => '2026-10-08', 'end_date' => '2026-10-09'])->save();
        $user = User::factory()->create();
        $workflow = app(RentalWorkflow::class);
        Mail::fake();
        $first = $workflow->approve($firstRequest, $user->id);
        $second = $workflow->approve($secondRequest, $user->id);
        $workflow->start($first);
        $firstDeliveredAt = $first->fresh()->delivered_at;
        $this->travelTo(Carbon::parse('2026-10-08 13:00', 'America/Santiago'));
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(ListRentals::class)->callTableAction('start', $second)
            ->assertNotified(Notification::make()->danger()->title('No se pudo completar la acción')
                ->body('El vehículo no está disponible para la entrega: tiene otro arriendo activo o una devolución en período de bloqueo o limpieza.'));

        $this->assertDatabaseHas('rentals', ['id' => $first->id, 'status' => 'active', 'returned_at' => null]);
        $this->assertSame($firstDeliveredAt->timestamp, $first->fresh()->delivered_at->timestamp);
        $this->assertDatabaseHas('rentals', ['id' => $second->id, 'status' => 'reserved', 'delivered_at' => null]);
        Mail::assertNothingOutgoing();
    }

    #[TestWith(['2026-10-08 00:00:00', '2026-10-08 12:00:00'])]
    #[TestWith(['2026-10-08 00:30:00', '2026-10-08 23:59:59'])]
    #[TestWith(['2026-10-07 23:30:00', '2026-10-08 00:30:00'])]
    #[TestWith(['2026-10-07 23:30:00', '2026-10-08 01:29:59'])]
    public function test_delivery_is_rejected_during_the_actual_return_day_or_cleanup(string $returnedAt, string $attemptedAt): void
    {
        $vehicle = $this->vehicle();
        $previous = $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03',
            'status' => 'completed', 'returned_at' => Carbon::parse($returnedAt, 'America/Santiago')->utc()]);
        $rental = $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-08', 'end_date' => '2026-10-09',
            'start_time' => '13:00', 'end_time' => '18:00', 'status' => 'reserved']);
        $this->travelTo(Carbon::parse($attemptedAt, 'America/Santiago'));
        Mail::fake();

        try {
            app(RentalWorkflow::class)->start($rental);
            $this->fail('Delivery must wait for both the return day and cleanup to end.');
        } catch (ValidationException $exception) {
            $this->assertSame('El vehículo no está disponible para la entrega: tiene otro arriendo activo o una devolución en período de bloqueo o limpieza.', $exception->errors()['workflow'][0]);
        }

        $this->assertDatabaseHas('rentals', ['id' => $rental->id, 'status' => 'reserved', 'delivered_at' => null]);
        $this->assertSame($previous->returned_at->timestamp, $previous->fresh()->returned_at->timestamp);
        Mail::assertNothingOutgoing();
    }

    #[TestWith(['2026-10-07 23:30:00', '2026-10-08 01:30:00'])]
    #[TestWith(['2026-10-07 21:00:00', '2026-10-08 00:00:00'])]
    public function test_delivery_succeeds_after_the_return_day_and_cleanup_end(string $returnedAt, string $attemptedAt): void
    {
        $vehicle = $this->vehicle();
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03',
            'status' => 'completed', 'returned_at' => Carbon::parse($returnedAt, 'America/Santiago')->utc()]);
        $rental = $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-08', 'end_date' => '2026-10-09',
            'start_time' => '13:00', 'end_time' => '18:00', 'status' => 'reserved']);
        $this->travelTo(Carbon::parse($attemptedAt, 'America/Santiago'));
        Mail::fake();

        app(RentalWorkflow::class)->start($rental);

        $this->assertSame('active', $rental->fresh()->status);
        $this->assertSame(now()->timestamp, $rental->fresh()->delivered_at->timestamp);
        Mail::assertQueued(RentalStartedMail::class, fn (RentalStartedMail $mail): bool => $mail->rental->id === $rental->id
            && $mail->hasTo($rental->customer->email));
        Mail::assertQueuedCount(1);
    }

    public function test_existing_reservation_of_a_disabled_vehicle_can_still_be_delivered_and_returned(): void
    {
        $vehicle = $this->vehicle(active: false);
        $rental = $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'reserved']);
        $workflow = app(RentalWorkflow::class);
        Mail::fake();

        $workflow->start($rental);

        $this->assertSame('active', $rental->fresh()->status);
        $this->assertSame(now()->timestamp, $rental->fresh()->delivered_at->timestamp);
        Mail::assertQueued(RentalStartedMail::class, 1);
        $workflow->complete($rental);
        $this->assertSame('completed', $rental->fresh()->status);
        $this->assertSame(now()->timestamp, $rental->fresh()->returned_at->timestamp);
        $this->assertFalse($vehicle->fresh()->is_active);
        Mail::assertQueuedCount(1);
    }

    public function test_delivery_email_is_discarded_when_its_transaction_rolls_back(): void
    {
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'reserved']);
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        DB::beginTransaction();

        app(RentalWorkflow::class)->start($rental);
        DB::rollBack();

        $this->assertSame('reserved', $rental->fresh()->status);
        $this->assertNull($rental->fresh()->delivered_at);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_conflicting_approval_rolls_back_customer_and_request_changes(): void
    {
        $request = $this->pendingRequest();
        $this->rental(['vehicle_id' => $request->vehicle_id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => 'reserved']);
        try {
            app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);
            $this->fail('Conflicting approval must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseMissing('customers', ['rut' => '123456789']);
        $this->assertDatabaseCount('rentals', 1);
    }

    public function test_active_rental_becomes_overdue_and_can_be_completed_into_history(): void
    {
        $request = $this->pendingRequest('2026-10-01', '2026-10-02');
        $user = User::factory()->create();
        Mail::fake();
        $this->actingAs($user);
        $workflow = app(RentalWorkflow::class);
        $rental = $workflow->approve($request, $user->id);
        $workflow->start($rental);
        $this->travel(3)->days();
        $this->assertSame('Atrasado', $rental->displayStatus());
        $this->assertFalse(Vehicle::query()->whereKey($request->vehicle_id)->availableBetween('2026-10-04', '2026-10-05')->exists());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListRentals::class)->callTableAction('complete', $rental)->assertHasNoActionErrors();
        $this->assertSame('completed', $rental->fresh()->status);
        $this->assertNotNull($rental->fresh()->returned_at);
        $entry = ActivityLog::query()->where('subject_type', 'Rental')->where('subject_id', $rental->id)->where('action', 'updated')->latest('id')->firstOrFail();
        $this->assertSame($user->id, $entry->actor_id);
        $this->assertSame(['returned_at', 'status'], $entry->changed_fields);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        Mail::assertNotQueued(RentalCancelledMail::class);
        Livewire::test(ListRentals::class)->assertCanNotSeeTableRecords([$rental]);
        Livewire::test(RentalHistory::class)->assertCanSeeTableRecords([$rental]);
        $this->assertTrue(Vehicle::query()->whereKey($request->vehicle_id)->availableBetween('2026-10-05', '2026-10-06')->exists());
    }

    public function test_active_rental_with_agreed_return_time_becomes_overdue_from_the_next_minute(): void
    {
        $timed = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-02', 'end_time' => '18:00', 'status' => 'active']);
        $untimed = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-02', 'status' => 'active']);
        $futureSearch = '/vehiculos?start_date=2026-10-05&end_date=2026-10-06&start_time=09:00&end_time=18:00';

        $this->travelTo(Carbon::parse('2026-10-02 18:00:59', config('app.business_timezone')));

        $this->assertSame('Activo', $timed->fresh()->displayStatus());
        $this->assertFalse(Rental::query()->overdue()->whereKey($timed)->exists());
        $this->get($futureSearch)->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 2));

        $this->travelTo(Carbon::parse('2026-10-02 18:01', config('app.business_timezone')));

        $this->assertSame('Atrasado', $timed->fresh()->displayStatus());
        $this->assertTrue(Rental::query()->overdue()->whereKey($timed)->exists());
        $this->assertSame('Activo', $untimed->fresh()->displayStatus());
        $this->assertFalse(Rental::query()->overdue()->whereKey($untimed)->exists());
        $this->get($futureSearch)->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1)->where('vehicles.data.0.id', $untimed->vehicle_id));

        $this->travelTo(Carbon::parse('2026-10-03 00:00', config('app.business_timezone')));

        $this->assertSame('Atrasado', $untimed->fresh()->displayStatus());
        $this->assertTrue(Rental::query()->overdue()->whereKey($untimed)->exists());
    }

    public function test_overdue_reservation_cancellation_emails_associated_customer_once_and_releases_vehicle(): void
    {
        $request = $this->pendingRequest('2026-10-02', '2026-10-03');
        Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'cliente-cancelado@example.com']);
        Mail::fake();
        $workflow = app(RentalWorkflow::class);
        $rental = $workflow->approve($request, User::factory()->create()->id);
        $this->travel(2)->days();

        $this->assertTrue($rental->fresh()->isOverdue());
        $this->get('/vehiculos?start_date=2026-10-06&end_date=2026-10-07&start_time=09:00&end_time=18:00')->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 0));
        $workflow->closeReservation($rental);

        $this->assertSame('cancelled', $rental->fresh()->status);
        $this->get('/vehiculos?start_date=2026-10-06&end_date=2026-10-07&start_time=09:00&end_time=18:00')->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1));
        Mail::assertQueued(RentalCancelledMail::class, function (RentalCancelledMail $mail): bool {
            $mail->assertTo('cliente-cancelado@example.com');
            $mail->assertHasSubject('Reserva cancelada por falta de retiro');
            $mail->assertSeeInText('Tu reserva fue cancelada porque el vehículo no se retiró dentro del período solicitado.');
            $mail->assertDontSeeInText('fue devuelto');
            $mail->assertDontSeeInText('arriendo finalizado');

            return true;
        });
        try {
            $workflow->closeReservation($rental);
            $this->fail('A cancelled reservation cannot be closed twice.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
        Mail::assertQueued(RentalCancelledMail::class, 1);
    }

    public function test_same_day_reservation_not_picked_up_becomes_overdue_and_closable_at_the_agreed_return_instant(): void
    {
        $user = User::factory()->create();
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-01',
            'start_time' => '13:00', 'end_time' => '14:00', 'status' => 'reserved', 'created_by_user_id' => $user->id]);
        $otherPeriodIsAvailable = fn (): bool => Vehicle::query()->whereKey($rental->vehicle_id)->availableBetween('2026-10-05', '2026-10-06')->exists();
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        $this->travelTo(Carbon::parse('2026-10-01 13:59:59', config('app.business_timezone')));

        $this->assertFalse($rental->fresh()->isOverdue());
        $this->assertFalse(Rental::query()->overdue()->whereKey($rental)->exists());
        $this->assertTrue($otherPeriodIsAvailable());
        Livewire::test(ListRentals::class)->assertActionHidden(TestAction::make('closeReservation')->table($rental));
        try {
            app(RentalWorkflow::class)->closeReservation($rental);
            $this->fail('A reservation cannot be closed before its agreed return instant.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        foreach (['2026-10-01 14:00:00', '2026-10-01 14:01'] as $instant) {
            $this->travelTo(Carbon::parse($instant, config('app.business_timezone')));

            $this->assertSame('Atrasado', $rental->fresh()->displayStatus());
            $this->assertTrue(Rental::query()->overdue()->whereKey($rental)->exists());
            $this->assertFalse($otherPeriodIsAvailable());
            Livewire::test(ListRentals::class)->assertActionVisible(TestAction::make('closeReservation')->table($rental));
        }

        app(RentalWorkflow::class)->closeReservation($rental);

        $this->assertSame('cancelled', $rental->fresh()->status);
        $this->assertTrue($otherPeriodIsAvailable());
        Mail::assertQueued(RentalCancelledMail::class, 1);
    }

    public function test_reservation_cannot_be_cancelled_before_its_pickup_day(): void
    {
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => 'reserved']);
        Mail::fake();

        try {
            app(RentalWorkflow::class)->closeReservation($rental);
            $this->fail('A reservation cannot be cancelled before its pickup day passes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        $this->assertSame('reserved', $rental->fresh()->status);
        Mail::assertNotQueued(RentalCancelledMail::class);
    }

    public function test_staff_records_customer_requested_cancellation_and_emails_associated_customer(): void
    {
        $customer = Customer::create(['rut' => '234567890', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'solicitud@example.test']);
        $rental = $this->rental(['customer_id' => $customer->id, 'vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'reserved']);
        $user = User::factory()->create();
        $reason = 'Cliente solicitó cancelar por cambio de planes. <script>alert(1)</script>';
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(ListRentals::class)
            ->assertActionVisible(TestAction::make('cancelBeforePickup')->table($rental))
            ->callTableAction('cancelBeforePickup', $rental, ['reason' => $reason])
            ->assertHasNoActionErrors();

        $cancelled = $rental->fresh();
        $this->assertDatabaseHas('rentals', [
            'id' => $rental->id,
            'status' => 'cancelled',
            'cancellation_reason' => $reason,
            'cancelled_by_user_id' => $user->id,
        ]);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertSame(now()->timestamp, $cancelled->cancelled_at->timestamp);
        $entry = ActivityLog::query()->where('subject_type', 'Rental')->where('subject_id', $rental->id)->where('action', 'updated')->sole();
        $this->assertSame($user->id, $entry->actor_id);
        Livewire::test(RentalHistory::class)->assertCanSeeTableRecords([$cancelled])
            ->assertSee('Motivo de cancelación')->assertSee('Cliente solicitó cancelar por cambio de planes.')
            ->assertSee('Cancelado por')->assertSee($user->name)->assertSee('Cancelado el');
        Mail::assertQueued(RentalCustomerCancellationMail::class, function (RentalCustomerCancellationMail $mail): bool {
            $mail->assertTo('solicitud@example.test');
            $mail->assertHasSubject('Reserva cancelada a solicitud del cliente');
            $mail->assertSeeInText('Cliente solicitó cancelar por cambio de planes.');
            $this->assertStringNotContainsString('<script>alert(1)</script>', $mail->render());

            return true;
        });
        Mail::assertNotQueued(RentalCancelledMail::class);
    }

    public function test_customer_requested_cancellation_requires_a_reason(): void
    {
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'reserved']);
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        Livewire::test(ListRentals::class)
            ->callTableAction('cancelBeforePickup', $rental, ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);
        Livewire::test(ListRentals::class)
            ->callTableAction('cancelBeforePickup', $rental, ['reason' => str_repeat('a', 2001)])
            ->assertHasActionErrors(['reason' => 'max']);

        $this->assertSame('reserved', $rental->fresh()->status);
        Mail::assertNotQueued(RentalCustomerCancellationMail::class);
    }

    public function test_customer_requested_cancellation_rejects_ineligible_and_stale_reservations(): void
    {
        $vehicleId = $this->vehicle()->id;
        $user = User::factory()->create();
        $today = $this->rental(['vehicle_id' => $vehicleId, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'reserved']);
        $overdue = $this->rental(['vehicle_id' => $vehicleId, 'start_date' => '2026-09-30', 'end_date' => '2026-10-03', 'status' => 'reserved']);
        $active = $this->rental(['vehicle_id' => $vehicleId, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'active']);
        $completed = $this->rental(['vehicle_id' => $vehicleId, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'completed']);
        $cancelled = $this->rental(['vehicle_id' => $vehicleId, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'cancelled']);
        $stale = $this->rental(['vehicle_id' => $vehicleId, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'reserved']);
        $workflow = app(RentalWorkflow::class);
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        Livewire::test(ListRentals::class)
            ->assertActionHidden(TestAction::make('cancelBeforePickup')->table($today))
            ->assertActionHidden(TestAction::make('cancelBeforePickup')->table($overdue))
            ->assertActionHidden(TestAction::make('cancelBeforePickup')->table($active));

        foreach ([$today, $overdue, $active, $completed, $cancelled] as $rental) {
            try {
                $workflow->cancelBeforePickup($rental, $user->id, 'Solicitud recibida.');
                $this->fail('Only a reserved rental with pickup strictly in the future can be cancelled this way.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('workflow', $exception->errors());
            }
        }

        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 2)->setTime(9, 0));
        try {
            $workflow->cancelBeforePickup($stale, $user->id, 'Solicitud recibida.');
            $this->fail('A stale cancellation must be rejected once its pickup day begins.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        foreach ([$today, $overdue, $active, $completed, $cancelled, $stale] as $rental) {
            $this->assertSame($rental->getOriginal('status'), $rental->fresh()->status);
        }
        Mail::assertNotQueued(RentalCustomerCancellationMail::class);
    }

    public function test_customer_requested_cancellation_email_is_queued_once_after_outer_transaction_commit(): void
    {
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'reserved']);
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        DB::beginTransaction();

        app(RentalWorkflow::class)->cancelBeforePickup($rental, User::factory()->create()->id, 'Solicitud recibida.');

        $this->assertDatabaseCount('jobs', 0);
        DB::commit();

        $this->assertDatabaseHas('rentals', ['id' => $rental->id, 'status' => 'cancelled']);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_customer_requested_cancellation_email_is_discarded_when_outer_transaction_rolls_back(): void
    {
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-02', 'end_date' => '2026-10-04', 'status' => 'reserved']);
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        DB::beginTransaction();

        app(RentalWorkflow::class)->cancelBeforePickup($rental, User::factory()->create()->id, 'Solicitud recibida.');

        $this->assertDatabaseCount('jobs', 0);
        DB::rollBack();

        $this->assertSame('reserved', $rental->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_cancellation_email_is_discarded_when_its_transaction_rolls_back(): void
    {
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-09-30', 'end_date' => '2026-10-02', 'status' => 'reserved']);
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false, 'mail.default' => 'array']);
        DB::beginTransaction();

        app(RentalWorkflow::class)->closeReservation($rental);
        DB::rollBack();

        $this->assertSame('reserved', $rental->fresh()->status);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_reserved_rental_can_start_on_its_date_and_expired_reservation_can_be_closed(): void
    {
        $request = $this->pendingRequest();
        Mail::fake();
        $workflow = app(RentalWorkflow::class);
        $user = User::factory()->create();
        $rental = $workflow->approve($request, $user->id);
        $this->travel(3)->days();
        $workflow->start($rental);
        $this->assertSame('active', $rental->fresh()->status);
        $this->assertNotNull($rental->fresh()->delivered_at);
        Mail::assertQueued(RentalStartedMail::class, 1);
        $other = $this->pendingRequest('2026-10-05', '2026-10-06');
        $reserved = $workflow->approve($other, $user->id);
        $this->travel(3)->days();
        $this->assertTrue($reserved->isOverdue());
        $workflow->closeReservation($reserved);
        $this->assertSame('cancelled', $reserved->fresh()->status);
    }

    public function test_same_day_rental_can_start_and_finishes_on_its_requested_date(): void
    {
        $request = $this->pendingRequest('2026-10-01', '2026-10-01');
        Mail::fake();
        $rental = app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);

        app(RentalWorkflow::class)->start($rental);

        $this->assertSame('active', $rental->fresh()->status);
    }

    #[TestWith(['14:00:00', '13:59:59', true])]
    #[TestWith(['14:00:00', '14:00:00', false])]
    #[TestWith([null, '23:59:59', true])]
    public function test_same_day_delivery_is_allowed_only_before_the_agreed_return_instant(?string $endTime, string $attemptedAt, bool $allowed): void
    {
        $user = User::factory()->create();
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-01',
            'start_time' => '13:00', 'end_time' => $endTime, 'status' => 'reserved', 'created_by_user_id' => $user->id]);
        $this->travelTo(Carbon::parse('2026-10-01 '.$attemptedAt, config('app.business_timezone')));
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        $allowed
            ? Livewire::test(ListRentals::class)->assertActionVisible(TestAction::make('start')->table($rental))
            : Livewire::test(ListRentals::class)->assertActionHidden(TestAction::make('start')->table($rental));

        try {
            app(RentalWorkflow::class)->start($rental);
            $this->assertTrue($allowed, 'Delivery must be rejected after the agreed return time.');
            $this->assertSame('active', $rental->fresh()->status);
            Mail::assertQueuedCount(1);
        } catch (ValidationException $exception) {
            $this->assertFalse($allowed);
            $this->assertSame('Solo puedes iniciar el arriendo dentro de su período solicitado.', $exception->errors()['workflow'][0]);
            $this->assertDatabaseHas('rentals', ['id' => $rental->id, 'status' => 'reserved', 'delivered_at' => null]);
            Mail::assertNothingOutgoing();
        }

        $this->assertSame($endTime, $rental->fresh()->getRawOriginal('end_time'));
    }

    public function test_delivery_confirmation_opened_before_the_return_time_is_rejected_after_it(): void
    {
        $user = User::factory()->create();
        $rental = $this->rental(['vehicle_id' => $this->vehicle()->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-01',
            'start_time' => '13:00', 'end_time' => '14:00', 'status' => 'reserved', 'created_by_user_id' => $user->id]);
        $this->travelTo(Carbon::parse('2026-10-01 13:59', config('app.business_timezone')));
        Mail::fake();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        $page = Livewire::test(ListRentals::class)->mountAction(TestAction::make('start')->table($rental));

        $this->travelTo(Carbon::parse('2026-10-01 14:01', config('app.business_timezone')));
        $page->callMountedAction()
            ->assertNotified(Notification::make()->danger()->title('No se pudo completar la acción')
                ->body('Solo puedes iniciar el arriendo dentro de su período solicitado.'));

        Livewire::test(ListRentals::class)->assertActionHidden(TestAction::make('start')->table($rental));
        $this->assertDatabaseHas('rentals', ['id' => $rental->id, 'status' => 'reserved', 'delivered_at' => null]);
        $this->assertFalse(ActivityLog::query()->where('subject_type', 'Rental')->where('subject_id', $rental->id)->where('action', 'updated')->exists());
        Mail::assertNothingOutgoing();
    }

    public function test_future_reservations_only_block_overlapping_ranges_including_boundaries(): void
    {
        $request = $this->pendingRequest('2026-11-01', '2026-11-02');
        $this->rental(['vehicle_id' => $request->vehicle_id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-02', 'status' => 'reserved']);
        $vehicle = $request->vehicle;
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00')
            ->assertInertia(fn (Assert $page) => $page->where('vehicles.data.0.id', $vehicle->id));
        $this->get('/vehiculos?start_date=2026-10-30&end_date=2026-11-02&start_time=09:00&end_time=18:00')
            ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 0));
        $this->get('/vehiculos?start_date=2026-11-02&end_date=2026-11-03&start_time=09:00&end_time=18:00')
            ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 0));
        $this->get('/vehiculos?start_date=2026-11-03&end_date=2026-11-05&start_time=09:00&end_time=18:00')
            ->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1));
    }

    public function test_single_day_rentals_block_only_their_calendar_day(): void
    {
        $vehicle = $this->vehicle();
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-01', 'status' => 'reserved']);

        $this->assertFalse(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-11-01', '2026-11-01')->exists());
        $this->assertFalse(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-11-01', '2026-11-02')->exists());
        $this->assertTrue(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-11-02', '2026-11-02')->exists());
        $this->assertTrue(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-11-02', '2026-11-03')->exists());
    }

    public function test_reserved_rental_cannot_start_on_its_exclusive_return_date(): void
    {
        $request = $this->pendingRequest('2026-10-01', '2026-10-02');
        $rental = app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);
        $this->travel(1)->days();

        try {
            app(RentalWorkflow::class)->start($rental);
            $this->fail('A rental cannot start on its exclusive return date.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }

        $this->assertSame('reserved', $rental->fresh()->status);
    }

    public function test_request_cannot_start_on_an_existing_rental_return_date(): void
    {
        $vehicle = $this->vehicle();
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'reserved']);
        $url = URL::temporarySignedRoute('rental.request', now()->addHours(2), [
            'vehicle' => $vehicle->id, 'start_date' => '2026-10-03', 'end_date' => '2026-10-05', 'start_time' => '09:00', 'end_time' => '18:00',
        ]);

        $this->post($url, $this->contact())->assertRedirect()->assertSessionHas('notice')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_pending_requests_do_not_block_dates(): void
    {
        $this->pendingRequest();
        $this->get('/vehiculos?start_date=2026-10-02&end_date=2026-10-06&start_time=09:00&end_time=18:00')->assertInertia(fn (Assert $page) => $page->has('vehicles.data', 1));
    }

    public function test_vehicle_states_reflect_rentals_and_maintenance_without_blocking_other_ranges(): void
    {
        $vehicle = $this->vehicle();
        $this->assertSame('Disponible', $vehicle->operationalStatus());
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-02', 'status' => 'reserved']);
        $this->assertSame('Disponible', $vehicle->operationalStatus());
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'active']);
        $this->assertSame('Arrendado', $vehicle->operationalStatus());
        $this->assertTrue(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-10-10', '2026-10-12')->exists());
        $this->maintenance(['vehicle_id' => $vehicle->id, 'status' => 'in_progress']);
        $this->assertSame('En mantención', $vehicle->operationalStatus());
        DB::table('maintenances')->update(['status' => 'completed', 'completed_at' => now()]);
        DB::table('rentals')->update(['status' => 'completed', 'delivered_at' => now(), 'returned_at' => now()]);
        $this->assertSame('Disponible', $vehicle->operationalStatus());
    }

    public function test_vehicle_can_enter_and_finish_maintenance_but_not_when_disabled(): void
    {
        $vehicle = $this->vehicle();
        $service = app(VehicleMaintenance::class);
        $user = User::factory()->create();
        $service->start($vehicle, $user->id, ['title' => 'Cambio de aceite']);
        $this->assertSame('En mantención', $vehicle->operationalStatus());
        $this->assertDatabaseHas('maintenances', ['vehicle_id' => $vehicle->id, 'user_id' => $user->id, 'status' => 'in_progress']);
        $service->complete($vehicle);
        $this->assertSame('Disponible', $vehicle->operationalStatus());
        $vehicle->update(['is_active' => false]);
        $this->assertSame('Desactivado', $vehicle->operationalStatus());
        try {
            $service->start($vehicle, $user->id, ['title' => 'Cambio de aceite']);
            $this->fail('Disabled vehicles cannot enter maintenance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('maintenance', $exception->errors());
        }
        $this->assertDatabaseCount('maintenances', 1);
    }

    public function test_maintenance_end_date_is_the_end_of_the_chilean_day_stored_in_utc(): void
    {
        $user = User::factory()->create();
        foreach ([
            ['2026-04-05 03:30:00 UTC', '2026-04-04', '2026-04-05 03:59:59'],
            ['2026-09-06 02:30:00 UTC', '2026-09-05', '2026-09-06 03:59:59'],
            ['2026-09-06 04:30:00 UTC', '2026-09-06', '2026-09-07 02:59:59'],
        ] as [$instant, $endDate, $expectedUtc]) {
            $this->travelTo(Carbon::parse($instant));
            $vehicle = $this->vehicle();
            app(VehicleMaintenance::class)->start($vehicle, $user->id, ['title' => 'Mantención', 'end_date' => $endDate]);
            $maintenance = $vehicle->maintenances()->sole();
            $this->assertSame($endDate, $maintenance->due_on->toDateString());
            $this->assertSame($expectedUtc, $maintenance->blocked_until->toDateTimeString());
        }
    }

    public function test_manual_maintenance_rejects_outstanding_reservations(): void
    {
        $vehicle = $this->vehicle();
        $this->rental(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-10', 'end_date' => '2026-10-12', 'status' => 'reserved']);

        try {
            app(VehicleMaintenance::class)->start($vehicle, User::factory()->create()->id, ['title' => 'Cambio de aceite', 'end_date' => '2026-10-05']);
            $this->fail('Maintenance must not start before outstanding reservations are resolved.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('maintenance', $exception->errors());
        }

        $this->assertDatabaseCount('maintenances', 0);
    }

    public function test_maintenance_panel_schedules_starts_completes_and_preserves_history(): void
    {
        $vehicle = $this->vehicle();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
        Livewire::test(ListMaintenances::class)->callAction('schedule', data: [
            'vehicle_id' => $vehicle->id, 'title' => 'Cambio de aceite', 'description' => 'Revisar filtros', 'due_on' => '2026-10-03',
        ])->assertHasNoActionErrors();
        $maintenance = Maintenance::firstOrFail();
        $this->assertSame('Próxima', $maintenance->displayStatus());
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'Maintenance', 'subject_id' => $maintenance->id, 'action' => 'created',
            'actor_id' => auth()->id(), 'created_at' => now()->toDateTimeString(),
        ]);
        $this->assertSame('Disponible', $vehicle->operationalStatus());
        Livewire::test(ListMaintenances::class)->assertCanSeeTableRecords([$maintenance])
            ->searchTable('toyota')->assertCanSeeTableRecords([$maintenance]);
        $this->travel(2)->days();
        $this->artisan('maintenances:activate-due')->assertSuccessful();
        Livewire::test(ListMaintenances::class)->assertCanSeeTableRecords([$maintenance]);
        $this->assertDatabaseCount('maintenances', 1);
        $this->assertSame('En curso', $maintenance->fresh()->displayStatus());
        $this->assertSame('2026-10-03', $maintenance->fresh()->due_on->toDateString());
        $this->assertSame('En mantención', $vehicle->operationalStatus());
        Livewire::test(ListMaintenances::class)->callTableAction('complete', $maintenance)->assertHasNoActionErrors();
        $this->assertSame('Realizada', $maintenance->fresh()->displayStatus());
        $entry = ActivityLog::query()->where('subject_type', 'Maintenance')->where('subject_id', $maintenance->id)->where('action', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(auth()->id(), $entry->actor_id);
        $this->assertSame(['completed_at', 'status'], $entry->changed_fields);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        $this->assertSame('Disponible', $vehicle->operationalStatus());
        Livewire::test(ListMaintenances::class)->assertCanNotSeeTableRecords([$maintenance]);
        Livewire::test(MaintenanceHistory::class)->assertCanSeeTableRecords([$maintenance]);
    }

    public function test_maintenance_schedule_rejects_empty_required_fields_without_creating_records(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());

        $component = Livewire::test(ListMaintenances::class)
            ->callAction('schedule', data: ['vehicle_id' => null, 'title' => '', 'description' => '', 'due_on' => null])
            ->assertHasActionErrors(['vehicle_id' => 'required', 'title' => 'required', 'description' => 'required', 'due_on' => 'required']);

        foreach (['vehículo', 'título', 'descripción', 'fecha programada'] as $attribute) {
            $this->assertContains("El campo {$attribute} es obligatorio.", $component->instance()->getErrorBag()->all());
        }

        $this->assertDatabaseCount('maintenances', 0);
    }

    public function test_panel_requests_leave_due_maintenances_to_the_scheduler(): void
    {
        $vehicle = $this->vehicle();
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $maintenance = Maintenance::create([
            'vehicle_id' => $vehicle->id,
            'user_id' => $user->id,
            'title' => 'Mantención vencida',
            'due_on' => now(config('app.business_timezone'))->subDay()->toDateString(),
            'status' => 'scheduled',
        ]);
        $activationQueries = 0;
        DB::listen(function (QueryExecuted $query) use (&$activationQueries): void {
            if (str_starts_with($query->sql, 'select "id", "vehicle_id" from "maintenances"')) {
                $activationQueries++;
            }
        });

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user)->get('/admin/rentals')->assertOk();

        $this->assertSame(0, $activationQueries);
        $this->assertSame('scheduled', $maintenance->fresh()->status);
        $this->artisan('maintenances:activate-due')->assertSuccessful();
        $this->assertSame('in_progress', $maintenance->fresh()->status);
    }

    public function test_maintenance_cancellation_and_disabled_vehicle_guard(): void
    {
        $vehicle = $this->vehicle();
        $user = User::factory()->create();
        $service = app(VehicleMaintenance::class);
        $data = ['vehicle_id' => $vehicle->id, 'title' => 'Revisión', 'due_on' => '2026-10-04'];
        $service->schedule($user->id, $data);
        $maintenance = Maintenance::firstOrFail();
        $service->cancel($maintenance);
        $this->assertSame('Cancelada', $maintenance->fresh()->displayStatus());
        $vehicle->update(['is_active' => false]);
        try {
            $service->schedule($user->id, $data);
            $this->fail('Disabled vehicles cannot schedule maintenance.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('maintenance', $exception->errors());
        }
        $this->assertDatabaseCount('maintenances', 1);
    }

    public function test_closed_maintenance_alert_reappears_after_24_hours_with_database_queue(): void
    {
        $vehicle = $this->vehicle();
        $inactiveVehicle = $this->vehicle('SUV', 'Manual', false);
        $service = app(VehicleMaintenance::class);
        config(['queue.default' => 'database']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);
        $inactiveAdmin = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $service->schedule($admin->id, ['vehicle_id' => $vehicle->id, 'title' => 'Revisión de frenos', 'due_on' => '2026-10-05']);
        $maintenance = Maintenance::query()->where('vehicle_id', $vehicle->id)->firstOrFail();
        Maintenance::create(['vehicle_id' => $vehicle->id, 'user_id' => $admin->id, 'title' => 'Aún lejana', 'due_on' => '2026-10-10', 'status' => 'scheduled']);
        Maintenance::create(['vehicle_id' => $inactiveVehicle->id, 'user_id' => $admin->id, 'title' => 'Vehículo inactivo', 'due_on' => '2026-10-02', 'status' => 'scheduled']);

        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->assertSame(0, $admin->notifications()->count());
        $this->travel(1)->days();
        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);
        Livewire::test(DatabaseNotifications::class)
            ->assertSeeText('Próxima mantención')
            ->assertSeeText('Revisión de frenos');

        foreach ([$admin, $employee] as $staffMember) {
            $this->assertSame(1, $staffMember->notifications()->count());
            $notification = $staffMember->notifications()->firstOrFail();
            $this->assertSame($maintenance->id, $notification->data['viewData']['maintenance_id']);
            $this->assertSame('scheduled_upcoming', $notification->data['viewData']['alert_state']);
            $this->assertSame('Próxima mantención', $notification->data['title']);
        }
        $this->assertSame(0, $inactiveAdmin->notifications()->count());
        $this->assertDatabaseCount('maintenance_alert_deliveries', 2);

        $adminAlert = $admin->notifications()->firstOrFail();
        Livewire::test(DatabaseNotifications::class)->call('removeNotification', $adminAlert->id);
        $this->assertDatabaseMissing('notifications', ['id' => $adminAlert->id]);
        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->assertSame(0, $admin->notifications()->count());
        $this->travel(1)->day();
        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->assertSame(1, $admin->notifications()->count());
        $this->assertSame(1, $employee->notifications()->count());
        $this->assertDatabaseCount('maintenance_alert_deliveries', 2);
        $this->assertDatabaseCount('jobs', 0);

        $this->travel(2)->days();
        $this->artisan('maintenances:activate-due')->assertSuccessful();
        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->assertSame('in_progress', $maintenance->fresh()->status);
        $this->assertSame('En mantención', $vehicle->operationalStatus());
        $this->assertSame(2, $admin->notifications()->count());
        $this->assertSame('in_progress', $admin->notifications()->latest('created_at')->firstOrFail()->data['viewData']['alert_state']);

        $service->complete($vehicle, $maintenance);
        $this->artisan('maintenances:notify-alerts')->assertSuccessful();
        $this->assertSame(2, $admin->notifications()->count());
    }

    public function test_due_maintenance_waits_for_conflicts_seen_on_another_postgres_connection(): void
    {
        $vehicle = $this->vehicle();
        $service = app(VehicleMaintenance::class);
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $service->schedule($user->id, ['vehicle_id' => $vehicle->id, 'title' => 'Revisión', 'due_on' => '2026-10-02']);
        $maintenance = Maintenance::firstOrFail();
        $connectionName = 'maintenance_conflict_test';
        config(['database.connections.'.$connectionName => config('database.connections.pgsql')]);

        try {
            $this->rental([
                'vehicle_id' => $vehicle->id, 'start_date' => '2026-10-02', 'end_date' => '2026-10-03', 'status' => 'reserved',
            ], $connectionName);
            $this->travel(1)->days();

            $this->assertSame(0, $service->activateDue());
            $this->assertSame('scheduled', $maintenance->fresh()->status);
            $this->assertSame('Pendiente', $maintenance->fresh()->displayStatus());
            $this->assertSame('Mantención pendiente', $vehicle->fresh()->operationalStatus());
            $this->artisan('maintenances:notify-alerts')->assertSuccessful();
            $pendingAlert = $user->notifications()->firstOrFail();
            $this->assertSame('scheduled_pending', $pendingAlert->data['viewData']['alert_state']);
            $this->assertFalse(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-10-02', '2026-10-03')->exists());

            DB::connection($connectionName)->table('rentals')->where('vehicle_id', $vehicle->id)->update(['status' => 'cancelled']);
            $this->assertSame(1, $service->activateDue());
            $this->assertSame('in_progress', $maintenance->fresh()->status);
            $this->assertSame(0, $service->activateDue());
            $this->artisan('maintenances:notify-alerts')->assertSuccessful();
            $this->assertSame(2, $user->notifications()->count());

            $service->complete($vehicle, $maintenance);
            $this->assertTrue(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-10-02', '2026-10-03')->exists());
        } finally {
            DB::purge($connectionName);
        }
    }

    public function test_today_maintenance_starts_immediately_and_cancelled_dates_do_not_activate(): void
    {
        $vehicle = $this->vehicle();
        $service = app(VehicleMaintenance::class);
        $user = User::factory()->create();
        $service->schedule($user->id, ['vehicle_id' => $vehicle->id, 'title' => 'Hoy', 'due_on' => '2026-10-01']);
        $this->assertSame('in_progress', Maintenance::firstOrFail()->status);
        $service->schedule($user->id, ['vehicle_id' => $vehicle->id, 'title' => 'Cancelada', 'due_on' => '2026-10-04']);
        $cancelled = Maintenance::latest('id')->firstOrFail();
        $service->cancel($cancelled);
        $this->travel(5)->days();
        $service->activateDue();
        $this->assertSame('cancelled', $cancelled->fresh()->status);
    }

    public function test_customers_are_created_on_approval_and_deleted_customers_are_reused(): void
    {
        $request = $this->pendingRequest();
        $user = User::factory()->create();
        $workflow = app(RentalWorkflow::class);
        $this->assertDatabaseCount('customers', 0);
        $rental = $workflow->approve($request, $user->id);
        $customer = $rental->customer;
        $this->assertDatabaseCount('customers', 1);
        $customer->delete();
        $this->assertSame(0, Customer::count());
        $this->assertSame($customer->id, $rental->fresh()->customer->id);
        $next = $workflow->approve($this->pendingRequest(), $user->id);
        $this->assertSame($customer->id, $next->customer_id);
        $this->assertSame(1, Customer::count());
        $this->assertDatabaseCount('customers', 1);
        $this->assertFalse($next->customer->trashed());
    }

    public function test_address_is_transferred_to_customer_on_approval_and_empty_addresses_preserve_existing_data(): void
    {
        $vehicle = $this->vehicle();
        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();
        $request = ReservationRequest::firstOrFail();
        $this->assertSame('Av. República 123, Limache', $request->contact_address);
        $this->assertDatabaseCount('customers', 0);
        $user = User::factory()->create();
        $workflow = app(RentalWorkflow::class);
        $rental = $workflow->approve($request, $user->id);
        $this->assertSame('Av. República 123, Limache', $rental->customer->address);
        $nextRequest = $this->pendingRequest(rut: $request->contact_rut);
        $nextRequest->update(['contact_address' => 'Los Aromos 456, Limache']);
        $nextRental = $workflow->approve($nextRequest, $user->id);
        $this->assertSame($rental->customer_id, $nextRental->customer_id);
        $this->assertSame('Los Aromos 456, Limache', $nextRental->customer->address);
        $lastRental = $workflow->approve($this->pendingRequest(rut: $request->contact_rut), $user->id);
        $this->assertSame($rental->customer_id, $lastRental->customer_id);
        $this->assertSame('Los Aromos 456, Limache', $lastRental->customer->address);
    }

    public function test_address_is_optional_and_validated_before_creating_requests(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        foreach ([str_repeat('a', 256), ['invalid']] as $address) {
            $this->post($url, array_replace($this->contact(), ['direccion' => $address]))->assertSessionHasErrors('direccion');
        }
        $this->assertDatabaseCount('reservation_requests', 0);
        $contact = $this->contact();
        unset($contact['direccion']);
        $this->post($url, $contact)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull(ReservationRequest::firstOrFail()->contact_address);
    }

    public function test_monthly_reports_rank_actual_rentals_and_keep_archived_records(): void
    {
        $suv = $this->vehicle();
        $hatchback = $this->vehicle('Hatchback');
        $ana = Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com']);
        $juan = Customer::create(['rut' => '987654321', 'first_name' => 'Juan', 'last_name' => 'Soto', 'email' => 'juan@example.com']);
        foreach ([
            ['2026-10-01', 'active', 100000, 0], ['2026-10-15', 'completed', 40000, 10000],
            ['2026-10-31', 'completed', 35000, 5000], ['2026-10-10', 'reserved', 80000, 15000],
            ['2026-10-11', 'cancelled', 90000, 25000], ['2026-09-30', 'completed', 60000, 10000],
            ['2026-11-01', 'active', 70000, 0],
        ] as [$date, $status, $rate, $discount]) {
            $this->rental(['vehicle_id' => $suv->id, 'customer_id' => $ana->id, 'start_date' => $date,
                'end_date' => '2026-11-03', 'status' => $status, 'agreed_daily_rate' => $rate, 'discount' => $discount]);
        }
        $this->rental(['vehicle_id' => $hatchback->id, 'customer_id' => $juan->id, 'start_date' => '2026-10-03',
            'end_date' => '2026-10-05', 'status' => 'completed', 'agreed_daily_rate' => 25000, 'discount' => 20000]);
        $ana->delete();
        $suv->update(['is_active' => false]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $report = app(MonthlyRentalReport::class)->forMonth('2026-10');
        $this->assertCount(3, DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(4, $report['total']);
        $this->assertSame('Octubre 2026', $report['month_label']);
        $this->assertSame($suv->id, $report['vehicles'][0]['id']);
        $this->assertSame(3, $report['vehicles'][0]['count']);
        $this->assertStringContainsString($suv->license_plate, $report['vehicles'][0]['label']);
        $this->assertSame($hatchback->id, $report['vehicles'][1]['id']);
        $this->assertSame(1, $report['vehicles'][1]['count']);
        $this->assertSame(['name' => 'SUV', 'count' => 3, 'percentage' => 75.0], $report['categories'][0]);
        $this->assertSame(['name' => 'Hatchback', 'count' => 1, 'percentage' => 25.0], $report['categories'][1]);
        $this->assertSame($ana->id, $report['clients'][0]['id']);
        $this->assertSame(3, $report['clients'][0]['count']);
        $this->assertSame($juan->id, $report['clients'][1]['id']);
        $this->assertSame(1, $report['clients'][1]['count']);
        $this->assertSame(1, app(MonthlyRentalReport::class)->forMonth('2026-09')['total']);
    }

    public function test_reports_page_switches_month_and_handles_empty_and_invalid_months(): void
    {
        $vehicle = $this->vehicle();
        $user = User::factory()->create();
        $customer = Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com']);
        $this->rental(['vehicle_id' => $vehicle->id, 'customer_id' => $customer->id, 'start_date' => '2026-09-30', 'end_date' => '2026-10-02', 'status' => 'completed']);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        $this->get('/admin/reportes-estadisticos')->assertOk();
        Livewire::test(StatisticalReports::class)->assertSee('No hay arriendos para este mes')
            ->set('month', '2026-09')->call('applyMonth')->assertHasNoErrors()->assertSet('reportMonth', '2026-09')
            ->assertSee('Septiembre 2026')->assertSee('1 arriendo')->assertSee($vehicle->license_plate)
            ->assertSee('Ana Pérez')->assertSee('SUV')->assertSee('Clientes más frecuentes')
            ->set('month', '2026-13')->call('applyMonth')->assertHasErrors(['month'])->assertSet('reportMonth', '2026-09')
            ->set('month', '2026-11')->call('applyMonth')->assertHasNoErrors()->assertSee('No hay arriendos para este mes');
    }

    public function test_report_charts_render_with_monthly_report_data(): void
    {
        $vehicle = $this->vehicle();
        $categoryVehicle = $this->vehicle('Hatchback');
        $customer = Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com']);
        $this->rental(['vehicle_id' => $vehicle->id, 'customer_id' => $customer->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-02', 'status' => 'completed']);
        $this->rental(['vehicle_id' => $categoryVehicle->id, 'customer_id' => $customer->id, 'start_date' => '2026-10-03', 'end_date' => '2026-10-04', 'status' => 'active']);
        $report = app(MonthlyRentalReport::class)->forMonth('2026-10');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
        Livewire::test(VehicleRentalsChart::class, ['rows' => $report['vehicles']])
            ->assertSuccessful()->assertSee('Vehículos más arrendados')->assertSee($vehicle->license_plate);
        Livewire::test(CategoryRentalsChart::class, ['rows' => $report['categories']])
            ->assertSuccessful()->assertSee('Categorías más utilizadas')->assertSee('SUV (50%)')->assertSee('Hatchback (50%)');
    }

    public function test_reports_are_not_accessible_to_guests_or_inactive_staff(): void
    {
        $this->get('/admin/reportes-estadisticos')->assertRedirect('/admin/login');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['is_active' => false]));
        $this->get('/admin/reportes-estadisticos')->assertForbidden();
        Livewire::test(StatisticalReports::class)->assertForbidden();
    }

    public function test_report_rankings_are_limited_to_ten_and_category_percentages_use_all_rentals(): void
    {
        for ($index = 1; $index <= 11; $index++) {
            $vehicle = $this->vehicle('Categoría '.$index);
            $customer = Customer::create(['rut' => (string) (123456780 + $index), 'first_name' => 'Cliente '.$index, 'last_name' => 'Prueba', 'email' => 'cliente'.$index.'@example.com']);
            $this->rental(['vehicle_id' => $vehicle->id, 'customer_id' => $customer->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-02', 'status' => 'completed']);
        }
        $report = app(MonthlyRentalReport::class)->forMonth('2026-10');
        $this->assertSame(11, $report['total']);
        $this->assertCount(10, $report['vehicles']);
        $this->assertCount(10, $report['clients']);
        $this->assertCount(11, $report['categories']);
        $this->assertEquals(9.1, $report['categories'][0]['percentage']);
    }

    private function rental(array $attributes, ?string $connection = null): Rental
    {
        return Rental::on($connection)->create($attributes + [
            'customer_id' => $attributes['customer_id'] ?? Customer::firstOrCreate(
                ['rut' => '987654321'],
                ['first_name' => 'Cliente', 'last_name' => 'Existente', 'email' => 'existente@example.com'],
            )->id,
            'created_by_user_id' => $attributes['created_by_user_id'] ?? auth()->id() ?? User::factory()->create()->id,
            'agreed_daily_rate' => 45000,
            'delivered_at' => in_array($attributes['status'], ['active', 'completed'], true) ? now() : null,
            'returned_at' => $attributes['status'] === 'completed' ? now() : null,
        ]);
    }

    private function maintenance(array $attributes): Maintenance
    {
        return Maintenance::create($attributes + [
            'user_id' => auth()->id() ?? User::factory()->create()->id,
            'title' => 'Revisión',
            'due_on' => now(config('app.business_timezone'))->toDateString(),
            'started_at' => in_array($attributes['status'], ['in_progress', 'completed'], true) ? now() : null,
            'completed_at' => $attributes['status'] === 'completed' ? now() : null,
        ]);
    }

    private function pendingRequest(string $start = '2026-10-02', string $end = '2026-10-06', string $rut = '123456789'): ReservationRequest
    {
        return ReservationRequest::create(['vehicle_id' => $this->vehicle()->id, 'contact_first_name' => 'Ana', 'contact_last_name' => 'Pérez',
            'contact_rut' => $rut, 'contact_email' => 'ana@example.com', 'contact_phone' => '+56 9 1234 5678',
            'start_date' => $start, 'end_date' => $end, 'start_time' => '13:00', 'end_time' => Carbon::parse($end)->isSaturday() ? '14:00' : '18:00', 'status' => 'pending']);
    }

    private function assertLostVehicleReturnsToCatalog(Vehicle $vehicle, callable $loseAvailability, ?array $contact = null): void
    {
        Mail::fake();
        $staff = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $alternative = $this->vehicle('Sedán');
        $url = $this->requestUrl($vehicle->id);
        $this->get($url)->assertOk();

        $loseAvailability();
        $location = $this->post($url, $contact ?? $this->contact())->assertRedirect()->assertSessionHas('notice')->assertSessionHasNoErrors()->headers->get('Location');

        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertEqualsCanonicalizing(['start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00'], $query);
        $this->get($location)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Vehicles')
            ->where('flash.notice', fn (string $notice): bool => str_contains($notice, 'Elige otro vehículo'))
            ->where('filters.start_date', '2026-10-02')->where('filters.end_date', '2026-10-06')
            ->where('filters.start_time', '13:00')->where('filters.end_time', '18:00')
            ->has('vehicles.data', 1)->where('vehicles.data.0.id', $alternative->id));
        $this->assertDatabaseCount('reservation_requests', 0);
        Mail::assertNothingQueued();
        $this->assertSame(0, $staff->notifications()->count());
    }

    private function requestUrl(int $vehicleId): string
    {
        return URL::temporarySignedRoute('rental.request', now()->addHours(2), ['vehicle' => $vehicleId, 'start_date' => '2026-10-02', 'end_date' => '2026-10-06', 'start_time' => '13:00', 'end_time' => '18:00']);
    }

    /**
     * Reads the payload the session handler stored, which the in-memory assertions don't exercise.
     *
     * @param  list<string>  $fields
     */
    private function assertPersistedSessionHasErrors(array $fields): void
    {
        $session = app('session.store');
        $payload = json_decode((string) $session->getHandler()->read($session->getId()), true);

        $this->assertSame('kept', $payload['private_data'] ?? null);
        $this->assertSame($fields, array_keys($payload['errors']['default']['messages'] ?? []));
    }

    private function contact(): array
    {
        return ['nombre' => 'Ana', 'apellido' => 'Pérez', 'rut' => '12.345.678-5', 'correo' => 'ana@example.com', 'telefono' => '+56 9 1234 5678', 'direccion' => 'Av. República 123, Limache'];
    }

    /** Redirects reorder their query and may add defaults, so only the path and the expected parameters are compared. */
    private function assertRedirectsTo(TestResponse $response, string $path, array $query): string
    {
        $location = (string) $response->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $actualQuery);
        $this->assertSame($path, parse_url($location, PHP_URL_PATH) ?? '/');
        $this->assertEquals($query, Arr::only($actualQuery, array_keys($query)));

        return $location;
    }

    private function vehicle(string $category = 'SUV', string $transmission = 'Automática', bool $active = true): Vehicle
    {
        $brand = Brand::firstOrCreate(['name' => 'Toyota']);
        $category = VehicleCategory::firstOrCreate(['name' => $category]);
        $model = VehicleModel::firstOrCreate(['brand_id' => $brand->id, 'name' => 'Modelo '.$category->name], ['vehicle_category_id' => $category->id]);
        $version = VehicleVersion::firstOrCreate(['vehicle_model_id' => $model->id, 'name' => $transmission], ['transmission' => $transmission, 'fuel_type' => 'Gasolina', 'passenger_capacity' => 5]);

        return Vehicle::create(['vehicle_version_id' => $version->id, 'license_plate' => 'TEST'.(Vehicle::count() + 1), 'year' => 2024, 'daily_rate' => 45000, 'is_active' => $active]);
    }
}
