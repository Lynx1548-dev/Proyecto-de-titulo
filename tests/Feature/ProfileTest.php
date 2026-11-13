<?php

namespace Tests\Feature;

use App\Filament\Auth\EditProfile;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerObservation;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use App\Services\RentalWorkflow;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertRedirect(route('filament.admin.auth.profile'));
        $this->get(route('filament.admin.auth.profile'))->assertOk()->assertSeeLivewire(EditProfile::class);
    }

    public function test_web_profile_accepts_a_150_character_name(): void
    {
        $user = User::factory()->create();
        $name = str_repeat('N', 150);

        $this->actingAs($user)->patch('/profile', [
            'name' => $name,
            'email' => $user->email,
        ])->assertSessionHasNoErrors()->assertRedirect('/profile');

        $this->assertSame($name, $user->fresh()->name);
    }

    public function test_web_profile_rejects_a_151_character_name(): void
    {
        $user = User::factory()->create();
        $originalName = $user->name;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => str_repeat('N', 151),
            'email' => $user->email,
        ])->assertSessionHasErrors('name')->assertRedirect('/profile');

        $this->assertSame($originalName, $user->fresh()->name);
    }

    public function test_profile_information_can_be_updated_with_current_password_when_email_changes(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'current_password' => 'password',
                'role' => 'admin',
                'is_active' => false,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('employee', $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_email_cannot_be_changed_without_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        $originalName = $user->name;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => 'Changed Name',
            'email' => 'new@example.com',
        ])
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/profile');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertSame($originalName, $user->fresh()->name);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_cannot_be_changed_with_an_incorrect_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => 'Changed Name',
            'email' => 'new@example.com',
            'current_password' => 'incorrect-password',
        ])
            ->assertSessionHasErrors('current_password')
            ->assertRedirect('/profile');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_filament_profile_requires_current_password_to_change_email(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        $originalPassword = $user->password;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com', 'currentPassword' => 'password'])
            ->set('data.role', 'admin')
            ->set('data.is_active', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame('new@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('employee', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertSame($originalPassword, $user->password);
    }

    public function test_filament_profile_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'new@example.com', 'currentPassword' => 'wrong-password'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_filament_profile_accepts_a_150_character_name(): void
    {
        $user = User::factory()->create();
        $name = str_repeat('N', 150);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => $name])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($name, $user->fresh()->name);
    }

    public function test_filament_profile_rejects_a_151_character_name(): void
    {
        $user = User::factory()->create();
        $originalName = $user->name;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => str_repeat('N', 151)])
            ->call('save')
            ->assertHasFormErrors(['name' => 'max']);

        $this->assertSame($originalName, $user->fresh()->name);
    }

    public function test_filament_profile_preserves_verification_when_only_name_changes(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        $verifiedAt = $user->email_verified_at->toDateTimeString();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Changed Name'])
            ->call('save')
            ->assertHasNoFormErrors();

        $user->refresh();

        $this->assertSame('Changed Name', $user->name);
        $this->assertSame($originalEmail, $user->email);
        $this->assertSame($verifiedAt, $user->email_verified_at?->toDateTimeString());
    }

    public function test_filament_profile_rejects_uppercase_email_without_changing_the_user(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => 'NEW@example.com', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasFormErrors(['email' => 'lowercase']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_web_profile_rejects_uppercase_email_without_changing_the_user(): void
    {
        $user = User::factory()->create();
        $originalEmail = $user->email;

        $this->actingAs($user)->from('/profile')->patch('/profile', [
            'name' => $user->name,
            'email' => 'NEW@example.com',
            'current_password' => 'password',
        ])->assertSessionHasErrors('email')->assertRedirect('/profile');

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_filament_profile_rejects_an_email_owned_by_another_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $originalEmail = $user->email;
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['email' => $other->email, 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasFormErrors(['email' => 'unique']);

        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame($other->email, $other->fresh()->email);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_last_active_administrator_cannot_delete_their_account(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors(['password' => 'No puedes eliminar tu cuenta porque eres el último administrador activo'])
            ->assertRedirect('/profile');

        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($user);
    }

    public function test_inactive_administrator_does_not_allow_last_active_administrator_deletion(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        User::factory()->create(['role' => 'admin', 'is_active' => false]);

        $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'password'])
            ->assertSessionHasErrors(['password' => 'No puedes eliminar tu cuenta porque eres el último administrador activo'])
            ->assertRedirect('/profile');

        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($user);
    }

    public function test_administrator_can_delete_their_account_when_another_active_administrator_remains(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $replacement = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
        $this->assertModelExists($replacement);
    }

    public function test_user_cannot_delete_their_account_while_rentals_are_associated(): void
    {
        $user = User::factory()->create();
        $rental = $this->createRentalForUser($user);

        $this->assertAccountDeletionBlocked($user);
        $this->assertModelExists($rental);
    }

    public function test_user_cannot_delete_their_account_while_maintenance_records_are_associated(): void
    {
        $user = User::factory()->create();
        $rental = $this->createRentalForUser(User::factory()->create());
        $maintenance = Maintenance::create([
            'vehicle_id' => $rental->vehicle_id,
            'user_id' => $user->id,
            'title' => 'Mantención registrada',
            'due_on' => '2026-10-01',
            'status' => 'scheduled',
        ]);

        $this->assertAccountDeletionBlocked($user);
        $this->assertModelExists($maintenance);
    }

    public function test_user_cannot_delete_their_account_while_rental_charges_are_associated(): void
    {
        $user = User::factory()->create();
        $rental = $this->createRentalForUser(User::factory()->create());
        $chargeId = DB::table('rental_charges')->insertGetId([
            'rental_id' => $rental->id,
            'user_id' => $user->id,
            'type' => 'late_fee',
            'description' => 'Cargo registrado',
            'amount' => 1000,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertAccountDeletionBlocked($user);
        $this->assertDatabaseHas('rental_charges', ['id' => $chargeId, 'user_id' => $user->id]);
    }

    public function test_user_cannot_delete_their_account_while_customer_observations_are_associated(): void
    {
        $user = User::factory()->create();
        $rental = $this->createRentalForUser(User::factory()->create());
        $observation = CustomerObservation::create([
            'customer_id' => $rental->customer_id,
            'user_id' => $user->id,
            'title' => 'Observación registrada',
            'description' => 'Registro asociado al empleado.',
        ]);

        $this->assertAccountDeletionBlocked($user);
        $this->assertModelExists($observation);
    }

    public function test_user_cannot_delete_their_account_after_rejecting_a_reservation_request(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $rental = $this->createRentalForUser(User::factory()->create());
        $request = $this->createReservationRequest($rental->vehicle_id);

        app(RentalWorkflow::class)->reject($request, $user->id, 'Vehículo no disponible.');
        $rejectedRequest = $request->fresh();

        $this->assertSame('rejected', $rejectedRequest->status);
        $this->assertSame($user->id, $rejectedRequest->resolved_by_user_id);
        $this->assertAccountDeletionBlocked($user);
        $this->assertDatabaseHas('reservation_requests', [
            'id' => $request->id,
            'status' => 'rejected',
            'resolved_by_user_id' => $user->id,
        ]);
    }

    public function test_user_can_delete_their_account_when_another_user_resolved_a_reservation_request(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $resolver = User::factory()->create();
        $rental = $this->createRentalForUser(User::factory()->create());
        $request = $this->createReservationRequest($rental->vehicle_id);

        app(RentalWorkflow::class)->reject($request, $resolver->id, 'Vehículo no disponible.');

        $this->actingAs($user)->delete('/profile', ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
        $this->assertDatabaseHas('reservation_requests', [
            'id' => $request->id,
            'status' => 'rejected',
            'resolved_by_user_id' => $resolver->id,
        ]);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrors('password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    private function assertAccountDeletionBlocked(User $user): void
    {
        $this->actingAs($user)->from('/profile')->delete('/profile', [
            'password' => 'password',
        ])
            ->assertSessionHasErrors(['password' => 'No puedes eliminar tu cuenta mientras tenga registros asociados.'])
            ->assertRedirect('/profile');

        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($user);
    }

    private function createReservationRequest(int $vehicleId): ReservationRequest
    {
        return ReservationRequest::create([
            'vehicle_id' => $vehicleId,
            'contact_first_name' => 'Camila',
            'contact_last_name' => 'Rojas',
            'contact_rut' => '987654321',
            'contact_email' => 'camila@example.test',
            'contact_phone' => '+56 9 9876 5432',
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-11',
            'status' => 'pending',
        ]);
    }

    private function createRentalForUser(User $user): Rental
    {
        $brand = Brand::create(['name' => 'Hyundai']);
        $category = VehicleCategory::create(['name' => 'Sedán']);
        $model = VehicleModel::create(['brand_id' => $brand->id, 'vehicle_category_id' => $category->id, 'name' => 'Elantra']);
        $version = VehicleVersion::create([
            'vehicle_model_id' => $model->id,
            'name' => 'Manual - Gasolina - 5 pasajeros - sin especificar maletas',
            'transmission' => 'Manual',
            'fuel_type' => 'Gasolina',
            'passenger_capacity' => 5,
        ]);
        $vehicle = Vehicle::create([
            'vehicle_version_id' => $version->id,
            'year' => 2024,
            'license_plate' => 'PRFL01',
            'daily_rate' => 45000,
        ]);
        $customer = Customer::create([
            'rut' => '123456789',
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'email' => 'ana@example.test',
        ]);

        return Rental::create([
            'customer_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'created_by_user_id' => $user->id,
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-02',
            'agreed_daily_rate' => 45000,
            'discount' => 0,
            'status' => 'reserved',
        ]);
    }
}
