<?php

namespace Tests\Feature;

use App\Filament\Resources\Rentals\Pages\ListRentals;
use App\Filament\Resources\Rentals\Pages\RentalHistory;
use App\Filament\Resources\ReservationRequests\Pages\ListReservationRequests;
use App\Filament\Resources\ReservationRequests\Pages\ReservationRequestHistory;
use App\Filament\Resources\ReservationRequests\Pages\ViewReservationRequest;
use App\Models\Brand;
use App\Models\Rental;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use App\Services\RentalWorkflow;
use App\Services\VehicleMaintenance;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;
use Tests\TestCase;

class VehicleCatalogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(now('America/Santiago')->setDate(2026, 10, 1)->setTime(12, 0));
        foreach (['0001_01_01_000000_create_users_table.php', '2026_09_29_030050_create_brands_table.php', '2026_09_29_030058_create_vehicle_categories_table.php', '2026_09_29_030107_create_vehicle_models_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        // Isolated SQLite fixtures: production migrations add PostgreSQL CHECK constraints.
        Schema::create('vehicle_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_model_id')->constrained();
            $table->string('name');
            $table->string('transmission');
            $table->string('fuel_type');
            $table->integer('passenger_capacity');
            $table->integer('luggage_capacity')->nullable();
            $table->timestamps();
        });
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_version_id')->constrained();
            $table->integer('year');
            $table->string('license_plate')->unique();
            $table->decimal('daily_rate', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->string('image')->nullable();
            $table->timestamps();
        });
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status');
            $table->foreignId('reservation_request_id')->nullable()->unique();
            $table->foreignId('customer_id')->nullable();
            $table->foreignId('created_by_user_id')->nullable();
            $table->decimal('agreed_daily_rate', 10, 2)->default(45000);
            $table->decimal('discount', 10, 2)->default(0);
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();
        });
        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained();
            $table->string('status');
            $table->timestamp('blocked_from')->nullable();
            $table->timestamp('blocked_until')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('reservation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained();
            $table->string('contact_first_name', 150);
            $table->string('contact_last_name', 150);
            $table->string('contact_rut', 20);
            $table->string('contact_email', 255);
            $table->string('contact_phone', 30);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('pending');
            $table->foreignId('resolved_by_user_id')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_09_29_030131_create_customers_table.php'))->up();
    }

    public function test_home_reads_active_vehicles_and_filter_options_from_database(): void
    {
        $vehicle = $this->vehicle('SUV', 'Automática');
        $this->vehicle('Hatchback', 'Manual', false);
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('hasSearched', false)->has('vehicles', 0));
        $this->get('/?start_date=2026-10-04&end_date=2026-10-06')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Home')
            ->has('vehicles', 1)->where('vehicles.0.id', $vehicle->id)->where('vehicles.0.marca', 'Toyota')
            ->where('vehicles.0.tipo', 'SUV')->where('vehicles.0.precio', 45000)->where('vehicles.0.imagen', null)
            ->where('filterOptions.categories', ['SUV'])->where('filterOptions.transmissions', ['Automática']));
    }

    public function test_transmission_and_category_filters_work_together(): void
    {
        $vehicle = $this->vehicle('SUV', 'Automática');
        $this->vehicle('SUV', 'Manual');
        $this->vehicle('Hatchback', 'Automática');
        $this->get('/?start_date=2026-10-04&end_date=2026-10-06&transmission=Automática&category=SUV')->assertInertia(fn (Assert $page) => $page
            ->has('vehicles', 1)->where('vehicles.0.id', $vehicle->id)->where('filters.category', 'SUV'));
        $this->get('/?category=Van')->assertInertia(fn (Assert $page) => $page->has('vehicles', 0));
    }

    public function test_overlapping_reserved_and_active_rentals_block_vehicles(): void
    {
        foreach (['reserved', 'active', 'completed', 'cancelled'] as $status) {
            $vehicle = $this->vehicle();
            DB::table('rentals')->insert(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => $status]);
        }
        $available = $this->vehicle();
        DB::table('rentals')->insert(['vehicle_id' => $available->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'reserved']);
        $this->get('/?start_date=2026-10-04&end_date=2026-10-05')->assertInertia(fn (Assert $page) => $page->has('vehicles', 3));
    }

    public function test_maintenance_status_does_not_replace_the_rental_period_filter(): void
    {
        foreach (['scheduled', 'in_progress', 'completed', 'cancelled'] as $status) {
            $vehicle = $this->vehicle();
            DB::table('maintenances')->insert(['vehicle_id' => $vehicle->id, 'status' => $status, 'blocked_from' => '2026-10-04 12:00:00', 'blocked_until' => '2026-10-05 12:00:00']);
        }
        $vehicle = $this->vehicle();
        DB::table('maintenances')->insert(['vehicle_id' => $vehicle->id, 'status' => 'in_progress']);
        $this->get('/?start_date=2026-10-04&end_date=2026-10-05')->assertInertia(fn (Assert $page) => $page->has('vehicles', 5));
    }

    public function test_invalid_dates_are_rejected(): void
    {
        $this->get('/?start_date=2026-09-30&end_date=2026-10-01')->assertSessionHasErrors('start_date');
        $this->get('/?start_date=2026-10-05&end_date=2026-10-04')->assertSessionHasErrors('end_date');
        $this->get('/?end_date=not-a-date')->assertSessionHasErrors('end_date');
    }

    public function test_request_page_uses_the_real_catalog_vehicle(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $this->get($url)->assertInertia(fn (Assert $page) => $page->component('RequestRental')->where('vehicle.id', $vehicle->id)
            ->where('period.start_date', '2026-10-04')->where('period.end_date', '2026-10-06')->where('days', 2));
        $vehicle->update(['is_active' => false]);
        $this->get($url)->assertNotFound();
        $this->get($this->requestUrl(9999))->assertNotFound();
    }

    public function test_submissions_keep_the_signed_period_and_store_pending_requests_once(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $contact = $this->contact() + ['start_date' => '2026-12-01', 'end_date' => '2026-12-10', 'status' => 'approved'];
        $this->post($url, $contact)->assertRedirect()->assertSessionHas('success');
        $this->post($url, $contact)->assertRedirect();
        $this->assertDatabaseCount('reservation_requests', 1);
        $this->assertDatabaseHas('reservation_requests', [
            'vehicle_id' => $vehicle->id, 'contact_first_name' => 'Ana', 'contact_email' => 'ana@example.com',
            'contact_rut' => '123456789', 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => 'pending',
            'resolved_by_user_id' => null, 'resolved_at' => null,
        ]);
    }

    public function test_altered_or_expired_period_links_are_rejected(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $this->post(str_replace('2026-10-06', '2026-10-09', $url), $this->contact())->assertForbidden();
        $this->travel(3)->hours();
        $this->post($url, $this->contact())->assertForbidden();
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_unavailable_vehicle_and_invalid_contact_cannot_create_requests(): void
    {
        $vehicle = $this->vehicle();
        $url = $this->requestUrl($vehicle->id);
        $this->post($url, ['correo' => 'invalid', 'rut' => 'invalid'])->assertSessionHasErrors(['nombre', 'apellido', 'rut', 'correo', 'telefono']);
        DB::table('rentals')->insert(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => 'reserved']);
        $this->post($url, $this->contact())->assertSessionHasErrors('availability');
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_requests_can_be_read_in_filament(): void
    {
        $vehicle = $this->vehicle();
        $this->post($this->requestUrl($vehicle->id), $this->contact())->assertRedirect();
        $reservation = ReservationRequest::firstOrFail();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
        Livewire::test(ListReservationRequests::class)->assertSuccessful()->assertCanSeeTableRecords([$reservation])->assertSee('Pendiente');
        Livewire::test(ViewReservationRequest::class, ['record' => $reservation->id])->assertSuccessful()->assertSee('ana@example.com')->assertSee('04/10/2026');
    }

    public function test_unsigned_request_link_recovers_the_period_selected_on_home(): void
    {
        $vehicle = $this->vehicle();
        $this->get('/?start_date=2026-10-04&end_date=2026-10-06')->assertOk();
        $response = $this->get('/solicitud/'.$vehicle->id.'?start_date=2026-12-01&end_date=2026-12-10')->assertRedirect();
        $this->get($response->headers->get('Location'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('RequestRental')
            ->where('period.start_date', '2026-10-04')->where('period.end_date', '2026-10-06'));
    }

    public function test_unsigned_request_without_selected_dates_returns_to_home(): void
    {
        $vehicle = $this->vehicle();
        $this->get('/solicitud/'.$vehicle->id)->assertRedirect(route('home'))->assertSessionHas('notice');
        $url = $this->requestUrl($vehicle->id);
        $this->get(str_replace('2026-10-06', '2026-10-09', $url))->assertForbidden();
    }

    public function test_accepting_today_creates_an_active_rental_and_moves_request_to_history(): void
    {
        $request = $this->pendingRequest('2026-10-01', '2026-10-03');
        $user = User::factory()->create();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);
        Livewire::test(ListReservationRequests::class)->callTableAction('approve', $request)->assertHasNoActionErrors();
        $rental = Rental::firstOrFail();
        $this->assertSame('active', $rental->status);
        $this->assertNotNull($rental->delivered_at);
        $this->assertSame($user->id, $rental->created_by_user_id);
        $this->assertSame('45000.00', $rental->agreed_daily_rate);
        $this->assertSame('approved', $request->fresh()->status);
        Livewire::test(ListReservationRequests::class)->assertCanNotSeeTableRecords([$request])->assertSee('No tienes solicitudes pendientes, recarga la página si tienes dudas');
        Livewire::test(ReservationRequestHistory::class)->assertCanSeeTableRecords([$request]);
        Livewire::test(ListRentals::class)->assertCanSeeTableRecords([$rental]);
    }

    public function test_future_approval_creates_a_reservation_and_repeated_approval_is_blocked(): void
    {
        $request = $this->pendingRequest();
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
    }

    public function test_rejection_records_the_reason_and_creates_no_rental(): void
    {
        $request = $this->pendingRequest();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create();
        $this->actingAs($user);
        Livewire::test(ListReservationRequests::class)->callTableAction('reject', $request, ['reason' => 'No disponible'])->assertHasNoActionErrors();
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame('No disponible', $request->fresh()->rejection_reason);
        $this->assertSame($user->id, $request->fresh()->resolved_by_user_id);
        $this->assertDatabaseCount('rentals', 0);
        Livewire::test(ReservationRequestHistory::class)->assertCanSeeTableRecords([$request]);
    }

    public function test_conflicting_approval_rolls_back_customer_and_request_changes(): void
    {
        $request = $this->pendingRequest();
        DB::table('rentals')->insert(['vehicle_id' => $request->vehicle_id, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06', 'status' => 'reserved']);
        try {
            app(RentalWorkflow::class)->approve($request, User::factory()->create()->id);
            $this->fail('Conflicting approval must fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('workflow', $exception->errors());
        }
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('rentals', 1);
    }

    public function test_active_rental_becomes_overdue_and_can_be_completed_into_history(): void
    {
        $request = $this->pendingRequest('2026-10-01', '2026-10-02');
        $user = User::factory()->create();
        $this->actingAs($user);
        $rental = app(RentalWorkflow::class)->approve($request, $user->id);
        $this->travel(3)->days();
        $this->assertSame('Atrasado', $rental->displayStatus());
        $this->assertTrue(Vehicle::query()->whereKey($request->vehicle_id)->availableBetween('2026-10-04', '2026-10-05')->exists());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ListRentals::class)->callTableAction('complete', $rental)->assertHasNoActionErrors();
        $this->assertSame('completed', $rental->fresh()->status);
        $this->assertNotNull($rental->fresh()->returned_at);
        Livewire::test(ListRentals::class)->assertCanNotSeeTableRecords([$rental]);
        Livewire::test(RentalHistory::class)->assertCanSeeTableRecords([$rental]);
        $this->assertTrue(Vehicle::query()->whereKey($request->vehicle_id)->availableBetween('2026-10-04', '2026-10-05')->exists());
    }

    public function test_reserved_rental_can_start_on_its_date_and_expired_reservation_can_be_closed(): void
    {
        $request = $this->pendingRequest();
        $workflow = app(RentalWorkflow::class);
        $user = User::factory()->create();
        $rental = $workflow->approve($request, $user->id);
        $this->travel(3)->days();
        $workflow->start($rental);
        $this->assertSame('active', $rental->fresh()->status);
        $this->assertNotNull($rental->fresh()->delivered_at);
        $other = $this->pendingRequest('2026-10-05', '2026-10-06');
        $reserved = $workflow->approve($other, $user->id);
        $this->travel(3)->days();
        $this->assertTrue($reserved->isOverdue());
        $workflow->closeReservation($reserved);
        $this->assertSame('cancelled', $reserved->fresh()->status);
    }

    public function test_future_reservations_only_block_overlapping_ranges_including_boundaries(): void
    {
        $request = $this->pendingRequest('2026-11-01', '2026-11-02');
        DB::table('rentals')->insert(['vehicle_id' => $request->vehicle_id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-02', 'status' => 'reserved']);
        foreach ([['2026-10-04', '2026-10-06', 1], ['2026-10-31', '2026-11-01', 0], ['2026-11-01', '2026-11-02', 0], ['2026-11-02', '2026-11-03', 0], ['2026-11-03', '2026-11-05', 1]] as [$start, $end, $count]) {
            $this->get('/?start_date='.$start.'&end_date='.$end)->assertInertia(fn (Assert $page) => $page->has('vehicles', $count));
        }
    }

    public function test_pending_requests_do_not_block_dates(): void
    {
        $this->pendingRequest();
        $this->get('/?start_date=2026-10-04&end_date=2026-10-06')->assertInertia(fn (Assert $page) => $page->has('vehicles', 1));
    }

    public function test_vehicle_states_reflect_rentals_and_maintenance_without_blocking_other_ranges(): void
    {
        $vehicle = $this->vehicle();
        $this->assertSame('Disponible', $vehicle->operationalStatus());
        DB::table('rentals')->insert(['vehicle_id' => $vehicle->id, 'start_date' => '2026-11-01', 'end_date' => '2026-11-02', 'status' => 'reserved']);
        $this->assertSame('Disponible', $vehicle->operationalStatus());
        DB::table('rentals')->insert(['vehicle_id' => $vehicle->id, 'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'status' => 'active']);
        $this->assertSame('Arrendado', $vehicle->operationalStatus());
        $this->assertTrue(Vehicle::query()->whereKey($vehicle->id)->availableBetween('2026-10-10', '2026-10-12')->exists());
        DB::table('maintenances')->insert(['vehicle_id' => $vehicle->id, 'status' => 'in_progress']);
        $this->assertSame('En mantención', $vehicle->operationalStatus());
        DB::table('maintenances')->update(['status' => 'completed']);
        DB::table('rentals')->update(['status' => 'completed']);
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

    private function pendingRequest(string $start = '2026-10-04', string $end = '2026-10-06'): ReservationRequest
    {
        return ReservationRequest::create(['vehicle_id' => $this->vehicle()->id, 'contact_first_name' => 'Ana', 'contact_last_name' => 'Pérez',
            'contact_rut' => '123456789', 'contact_email' => 'ana@example.com', 'contact_phone' => '+56 9 1234 5678',
            'start_date' => $start, 'end_date' => $end, 'status' => 'pending']);
    }

    private function requestUrl(int $vehicleId): string
    {
        return URL::temporarySignedRoute('rental.request', now()->addHours(2), ['vehicle' => $vehicleId, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06']);
    }

    private function contact(): array
    {
        return ['nombre' => 'Ana', 'apellido' => 'Pérez', 'rut' => '12.345.678-9', 'correo' => 'ana@example.com', 'telefono' => '+56 9 1234 5678'];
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
