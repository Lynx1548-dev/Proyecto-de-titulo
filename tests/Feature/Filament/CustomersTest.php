<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\ObservationsRelationManager;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerObservation;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class CustomersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
    }

    public function test_clients_are_listed_without_an_option_to_create_them(): void
    {
        $customer = $this->customer();
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$customer])->assertActionDoesNotExist('create');
        $this->assertFalse(CustomerResource::canCreate());
        $this->get('/admin/customers/create')->assertNotFound();
        $this->get('/admin/customers/9223372036854775808')->assertNotFound();
        $this->get('/admin/customers/abc/edit')->assertNotFound();
        $this->get('/admin/customers')->assertOk();
        $this->get('/admin/customers/'.$customer->id)->assertOk();
        $this->get('/admin/customers/'.$customer->id.'/edit')->assertOk();
    }

    public function test_customer_list_shows_addresses_with_safe_fallback_and_truncation(): void
    {
        $longAddress = str_repeat('Calle Los Robles 123, Villa Central, ', 4);
        $customerWithAddress = $this->customer();
        $customerWithAddress->update(['address' => $longAddress]);
        $customerWithHtml = $this->customer('98.765.432-1', 'Luis');
        $customerWithHtml->update(['address' => '<script>alert(1)</script>']);
        $customerWithoutAddress = $this->customer('87.654.321-0', 'Elena');

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$customerWithAddress, $customerWithHtml, $customerWithoutAddress])
            ->assertSee('Dirección')
            ->assertSee(substr($longAddress, 0, 80))
            ->assertDontSee($longAddress)
            ->assertSee('<script>alert(1)</script>')
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertSee('Sin dirección');
    }

    public function test_search_matches_contact_details_and_normalized_rut(): void
    {
        $customer = $this->customer();
        $other = $this->customer('987654321', 'Juan');
        $other->update(['last_name' => 'Soto', 'phone' => '987000000']);
        foreach (['ANA', 'Pérez', 'ana pérez', 'ANA@EXAMPLE.COM', '912345678', '123456789', '12.345.678-9'] as $search) {
            Livewire::test(ListCustomers::class)->searchTable($search)->assertCanSeeTableRecords([$customer])->assertCanNotSeeTableRecords([$other]);
        }
        Livewire::test(ListCustomers::class)->searchTable('Inexistente')->assertSee('No se encontraron clientes');
    }

    public function test_client_details_can_be_modified_with_unique_normalized_rut_validation(): void
    {
        $this->freezeTime();
        $customer = $this->customer();
        $other = $this->customer('98.765.432-5', 'Juan');
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm(['rut' => '987654325'])
            ->call('save')->assertHasFormErrors(['rut' => 'Este RUT ya pertenece a otro cliente.']);
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm([
            'first_name' => 'Ana María', 'rut' => '12.345.678-9', 'email' => 'ANA@EXAMPLE.COM', 'phone' => '999999999', 'address' => 'Limache',
        ])->call('save')->assertHasNoFormErrors()->assertRedirect(CustomerResource::getUrl('index'));
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'first_name' => 'Ana María', 'rut' => '123456789', 'email' => 'ana@example.com', 'address' => 'Limache']);
        $this->assertSame('98.765.432-5', $other->fresh()->rut);
        $entry = ActivityLog::query()->where('subject_type', 'Customer')->where('subject_id', $customer->id)->where('action', 'updated')->sole();
        $this->assertSame(auth()->id(), $entry->actor_id);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        $this->assertContains('address', $entry->changed_fields);
        foreach (['Ana María', 'ana@example.com', '999999999', 'Limache', '123456789'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $entry->toJson());
        }
    }

    public function test_observations_are_saved_for_the_selected_client_and_current_user(): void
    {
        $this->freezeTime();
        $customer = $this->customer();
        $other = $this->customer('987654321', 'Juan');
        $component = Livewire::test(ObservationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class]);
        $component->callTableAction('create', data: ['title' => 'Entrega puntual', 'description' => 'Devolvió el vehículo limpio y a tiempo.'])
            ->assertHasNoActionErrors();
        $observation = CustomerObservation::firstOrFail();
        $this->assertSame($customer->id, $observation->customer_id);
        $this->assertSame(auth()->id(), $observation->user_id);
        $this->assertNotNull($observation->created_at);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'CustomerObservation', 'subject_id' => $observation->id, 'action' => 'created',
            'actor_id' => auth()->id(), 'created_at' => now()->toDateTimeString(),
        ]);
        $entry = ActivityLog::query()->where('subject_type', 'CustomerObservation')->where('subject_id', $observation->id)->sole();
        $this->assertStringNotContainsString('Devolvió el vehículo limpio y a tiempo.', $entry->toJson());
        $component->assertCanSeeTableRecords([$observation])->callTableAction('view', $observation)
            ->assertSee('Devolvió el vehículo limpio y a tiempo.');
        Livewire::test(ObservationsRelationManager::class, ['ownerRecord' => $other, 'pageClass' => ViewCustomer::class])
            ->assertCanNotSeeTableRecords([$observation])->assertSee('Este cliente no tiene observaciones');
    }

    public function test_observation_date_is_shown_in_chilean_time_in_list_and_detail(): void
    {
        $this->travelTo(Carbon::parse('2026-04-05 03:30:00 UTC'));
        $customer = $this->customer();
        $observation = CustomerObservation::create([
            'customer_id' => $customer->id, 'user_id' => auth()->id(), 'title' => 'Observación', 'description' => 'Detalle',
        ]);

        Livewire::test(ObservationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class])
            ->assertSee('04/04/2026 23:30')->callTableAction('view', $observation)->assertSee('04/04/2026 23:30');
        $this->assertSame('2026-04-05 03:30:00', $observation->fresh()->created_at->toDateTimeString());
    }

    public function test_observation_requires_title_and_description(): void
    {
        Livewire::test(ObservationsRelationManager::class, ['ownerRecord' => $this->customer(), 'pageClass' => ViewCustomer::class])
            ->callTableAction('create', data: ['title' => '', 'description' => ''])->assertHasActionErrors(['title', 'description']);
        $this->assertDatabaseCount('customer_observations', 0);
    }

    public function test_deleting_client_removes_them_from_list_and_preserves_rental_and_observations(): void
    {
        $this->freezeTime();
        $customer = $this->customer();
        $brand = Brand::create(['name' => 'Toyota']);
        $category = VehicleCategory::create(['name' => 'Sedán']);
        $model = VehicleModel::create(['brand_id' => $brand->id, 'vehicle_category_id' => $category->id, 'name' => 'Corolla']);
        $version = VehicleVersion::create([
            'vehicle_model_id' => $model->id, 'name' => 'Manual', 'transmission' => 'Manual',
            'fuel_type' => 'Gasolina', 'passenger_capacity' => 5,
        ]);
        $vehicle = Vehicle::create(['vehicle_version_id' => $version->id, 'license_plate' => 'TEST12', 'year' => 2024, 'daily_rate' => 45000]);
        $rental = Rental::create([
            'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'created_by_user_id' => auth()->id(),
            'start_date' => now()->toDateString(), 'end_date' => now()->toDateString(),
            'agreed_daily_rate' => 45000, 'status' => 'completed', 'delivered_at' => now(), 'returned_at' => now(),
        ]);
        $observation = CustomerObservation::create(['customer_id' => $customer->id, 'user_id' => auth()->id(), 'title' => 'Buen cliente', 'description' => 'Sin incidentes.']);
        Livewire::test(ListCustomers::class)->callTableAction('delete', $customer)->assertHasNoActionErrors();
        $this->assertSoftDeleted($customer);
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'Customer', 'subject_id' => $customer->id, 'action' => 'deleted',
            'actor_id' => auth()->id(), 'created_at' => now()->toDateTimeString(),
        ]);
        Livewire::test(ListCustomers::class)->assertCanNotSeeTableRecords([$customer]);
        $this->assertSame($customer->id, $rental->fresh()->customer->id);
        $this->assertSame($customer->id, $observation->fresh()->customer->id);
        $this->get('/admin/customers/'.$customer->id.'/edit')->assertNotFound();
    }

    public function test_guest_and_inactive_users_cannot_access_clients(): void
    {
        $customer = $this->customer();
        auth()->logout();
        $this->get('/admin/customers')->assertRedirect('/admin/login');
        $this->actingAs(User::factory()->create(['is_active' => false]));
        $this->get('/admin/customers')->assertForbidden();
        $this->assertFalse(CustomerResource::canEdit($customer));
    }

    public function test_replacing_a_historical_rut_requires_a_valid_check_digit(): void
    {
        $customer = $this->customer();
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm(['rut' => '98.765.432-1'])
            ->call('save')->assertHasFormErrors(['rut' => 'El dígito verificador del RUT no es válido.']);
        $this->assertSame('12.345.678-9', $customer->fresh()->rut);
        foreach (['12.345.678-5' => '123456785', '10.000.013-k' => '10000013K', '12.345.675-0' => '123456750'] as $rut => $stored) {
            Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm(['rut' => $rut])->call('save')->assertHasNoFormErrors();
            $this->assertSame($stored, $customer->fresh()->rut);
        }
    }

    private function customer(string $rut = '12.345.678-9', string $name = 'Ana'): Customer
    {
        return Customer::create(['first_name' => $name, 'last_name' => 'Pérez', 'rut' => $rut,
            'email' => strtolower($name).'@example.com', 'phone' => '912345678']);
    }
}
