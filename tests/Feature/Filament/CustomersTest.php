<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\ObservationsRelationManager;
use App\Models\Customer;
use App\Models\CustomerObservation;
use App\Models\Rental;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CustomersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetTestSchema();
        $this->withoutVite();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('employee');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        foreach (['2026_09_29_030131_create_customers_table.php', '2026_10_01_120000_add_deleted_at_to_customers_table.php', '2026_09_29_030215_create_customer_observations_table.php'] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vehicle_id');
            $table->string('status');
            $table->date('due_on')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
        });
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
        $this->get('/admin/customers')->assertOk();
        $this->get('/admin/customers/'.$customer->id)->assertOk();
        $this->get('/admin/customers/'.$customer->id.'/edit')->assertOk();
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
        $customer = $this->customer();
        $other = $this->customer('98.765.432-1', 'Juan');
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm(['rut' => '987654321'])
            ->call('save')->assertHasFormErrors(['rut']);
        Livewire::test(EditCustomer::class, ['record' => $customer->id])->fillForm([
            'first_name' => 'Ana María', 'rut' => '12.345.678-9', 'email' => 'ANA@EXAMPLE.COM', 'phone' => '999999999', 'address' => 'Limache',
        ])->call('save')->assertHasNoFormErrors()->assertRedirect(CustomerResource::getUrl('index'));
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'first_name' => 'Ana María', 'rut' => '123456789', 'email' => 'ana@example.com', 'address' => 'Limache']);
        $this->assertSame('98.765.432-1', $other->fresh()->rut);
    }

    public function test_observations_are_saved_for_the_selected_client_and_current_user(): void
    {
        $customer = $this->customer();
        $other = $this->customer('987654321', 'Juan');
        $component = Livewire::test(ObservationsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomer::class]);
        $component->callTableAction('create', data: ['title' => 'Entrega puntual', 'description' => 'Devolvió el vehículo limpio y a tiempo.'])
            ->assertHasNoActionErrors();
        $observation = CustomerObservation::firstOrFail();
        $this->assertSame($customer->id, $observation->customer_id);
        $this->assertSame(auth()->id(), $observation->user_id);
        $this->assertNotNull($observation->created_at);
        $component->assertCanSeeTableRecords([$observation])->callTableAction('view', $observation)
            ->assertSee('Devolvió el vehículo limpio y a tiempo.');
        Livewire::test(ObservationsRelationManager::class, ['ownerRecord' => $other, 'pageClass' => ViewCustomer::class])
            ->assertCanNotSeeTableRecords([$observation])->assertSee('Este cliente no tiene observaciones');
    }

    public function test_observation_requires_title_and_description(): void
    {
        Livewire::test(ObservationsRelationManager::class, ['ownerRecord' => $this->customer(), 'pageClass' => ViewCustomer::class])
            ->callTableAction('create', data: ['title' => '', 'description' => ''])->assertHasActionErrors(['title', 'description']);
        $this->assertDatabaseCount('customer_observations', 0);
    }

    public function test_deleting_client_removes_them_from_list_and_preserves_rental_and_observations(): void
    {
        $customer = $this->customer();
        $rental = Rental::create(['customer_id' => $customer->id, 'status' => 'completed']);
        $observation = CustomerObservation::create(['customer_id' => $customer->id, 'user_id' => auth()->id(), 'title' => 'Buen cliente', 'description' => 'Sin incidentes.']);
        Livewire::test(ListCustomers::class)->callTableAction('delete', $customer)->assertHasNoActionErrors();
        $this->assertSoftDeleted($customer);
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

    private function customer(string $rut = '12.345.678-9', string $name = 'Ana'): Customer
    {
        return Customer::create(['first_name' => $name, 'last_name' => 'Pérez', 'rut' => $rut,
            'email' => strtolower($name).'@example.com', 'phone' => '912345678']);
    }
}
