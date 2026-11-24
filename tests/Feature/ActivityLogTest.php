<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Filament\Resources\ActivityLogs\ActivityLogResource;
use App\Filament\Resources\ActivityLogs\Pages\ManageActivityLogs;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerObservation;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use App\Services\ActivityRecorder;
use App\Services\RentalWorkflow;
use App\Services\VehicleMaintenance;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 1)->setTime(12, 0));
    }

    public function test_customer_history_records_actor_changes_soft_deletion_and_restoration_without_contact_values(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $this->actingAs($administrator);
        $customer = $this->customer();

        $customer->update(['address' => 'Dirección privada nueva', 'phone' => '+56 9 9999 9999']);
        $customer->delete();
        $customer->restore();

        $entries = ActivityLog::query()->where('subject_type', 'Customer')->where('subject_id', $customer->id)->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted', 'restored'], $entries->pluck('action')->all());
        $this->assertSame([$administrator->id], $entries->pluck('actor_id')->unique()->values()->all());
        $this->assertSame([$administrator->id], $entries->pluck('actor_id_at_event')->unique()->values()->all());
        $this->assertSame(['address', 'phone'], $entries[1]->changed_fields);
        foreach (['Dirección privada nueva', '+56 9 9999 9999', 'privado@example.test', '123456789'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $entries->toJson());
        }
    }

    public function test_deleting_an_account_preserves_historical_actor_and_distinguishes_anonymous_activity(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $customer = $this->customer();
        $customer->update(['first_name' => 'Nombre actualizado']);
        $entry = ActivityLog::query()->where('subject_type', 'Customer')->where('action', 'updated')->sole();
        $action = $entry->action;
        $occurredAt = $entry->created_at->timestamp;

        auth()->logout();
        $actor->delete();

        $entry->refresh();
        $this->assertNull($entry->actor_id);
        $this->assertSame($actor->id, $entry->actor_id_at_event);
        $this->assertSame($action, $entry->action);
        $this->assertSame($occurredAt, $entry->created_at->timestamp);

        $administrator = User::factory()->create(['role' => 'admin']);
        app(ActivityRecorder::class)->record('login.failed', null, null);
        $anonymousEntry = ActivityLog::query()->where('action', 'login.failed')->sole();

        $this->actingAs($administrator);
        Livewire::test(ManageActivityLogs::class)
            ->assertCanSeeTableRecords([$entry, $anonymousEntry])
            ->assertSee("Cuenta eliminada · ID {$actor->id}")
            ->assertSee('Sistema / no autenticado');
    }

    public function test_migration_backfills_historical_actor_ids_and_leaves_anonymous_events_unattributed(): void
    {
        $actor = User::factory()->create();
        $timestamp = now()->toDateTimeString();
        $migration = require database_path('migrations/2026_11_13_232643_add_actor_id_at_event_to_activity_logs_table.php');
        $migration->down();

        $attributedId = DB::table('activity_logs')->insertGetId([
            'actor_id' => $actor->id,
            'action' => 'updated',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $anonymousId = DB::table('activity_logs')->insertGetId([
            'actor_id' => null,
            'action' => 'login.failed',
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);
        $migration->up();

        $this->assertDatabaseHas('activity_logs', ['id' => $attributedId, 'actor_id' => $actor->id, 'actor_id_at_event' => $actor->id]);
        $this->assertDatabaseHas('activity_logs', ['id' => $anonymousId, 'actor_id' => null, 'actor_id_at_event' => null]);
    }

    public function test_legacy_activity_preserves_the_actor_id_after_account_deletion(): void
    {
        $actor = User::factory()->create();
        $entryId = DB::table('activity_logs')->insertGetId([
            'actor_id' => $actor->id,
            'action' => 'updated',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $actor->delete();

        $this->assertDatabaseHas('activity_logs', ['id' => $entryId, 'actor_id' => null, 'actor_id_at_event' => $actor->id]);
    }

    public function test_migration_rollback_preserves_historical_ids_for_deleted_accounts(): void
    {
        $actor = User::factory()->create();
        app(ActivityRecorder::class)->record('updated', null, $actor->id);
        $actor->delete();
        $migration = require database_path('migrations/2026_11_13_232643_add_actor_id_at_event_to_activity_logs_table.php');

        try {
            $migration->down();
            $this->fail('The migration removed irreplaceable historical actor IDs.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Cannot remove historical actor IDs', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('activity_logs', 'actor_id_at_event'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'updated', 'actor_id' => null, 'actor_id_at_event' => $actor->id]);
    }

    public function test_business_workflows_record_the_supported_resource_types(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $this->actingAs($administrator);
        $brand = Brand::create(['name' => 'Toyota']);
        $category = VehicleCategory::create(['name' => 'SUV']);
        $model = VehicleModel::create(['brand_id' => $brand->id, 'vehicle_category_id' => $category->id, 'name' => 'RAV4']);
        $version = VehicleVersion::create(['vehicle_model_id' => $model->id, 'name' => 'Manual', 'transmission' => 'Manual', 'fuel_type' => 'Gasolina', 'passenger_capacity' => 5]);
        $vehicle = Vehicle::create(['vehicle_version_id' => $version->id, 'license_plate' => 'LOGS12', 'year' => 2024, 'daily_rate' => 45000, 'is_active' => true]);
        $request = ReservationRequest::create(['vehicle_id' => $vehicle->id, 'contact_first_name' => 'Ana', 'contact_last_name' => 'Pérez', 'contact_rut' => '123456789', 'contact_email' => 'ana@example.test', 'contact_phone' => '+56 9 1234 5678', 'start_date' => '2026-10-05', 'end_date' => '2026-10-06', 'start_time' => '10:30', 'end_time' => '17:30', 'status' => 'pending']);

        $rental = app(RentalWorkflow::class)->approve($request, $administrator->id);
        $this->assertSame('10:30:00', $rental->fresh()->getRawOriginal('start_time'));
        $this->assertSame('17:30:00', $rental->fresh()->getRawOriginal('end_time'));
        app(VehicleMaintenance::class)->schedule($administrator->id, ['vehicle_id' => $vehicle->id, 'title' => 'Revisión', 'due_on' => '2026-10-10']);
        CustomerObservation::create(['customer_id' => $rental->customer_id, 'user_id' => $administrator->id, 'title' => 'Observación', 'description' => 'Contenido privado']);

        $this->assertSame(['Brand', 'Customer', 'CustomerObservation', 'Maintenance', 'Rental', 'ReservationRequest', 'User', 'Vehicle', 'VehicleCategory', 'VehicleModel', 'VehicleVersion'], ActivityLog::query()->where('action', 'created')->pluck('subject_type')->unique()->sort()->values()->all());
        $this->assertDatabaseHas('activity_logs', ['actor_id' => $administrator->id, 'actor_id_at_event' => $administrator->id, 'action' => 'updated', 'subject_type' => 'ReservationRequest', 'subject_id' => $request->id]);
        Livewire::test(ManageActivityLogs::class)->filterTable('subject_type', 'ReservationRequest')->filterTable('action', 'updated')
            ->assertSee(['Origen de resolución', 'Fecha de resolución', 'Resuelta por', 'Estado'])->assertDontSee('resolution_source');
        $this->assertStringNotContainsString('Contenido privado', ActivityLog::all()->toJson());
    }

    public function test_rolled_back_changes_do_not_leave_activity_entries(): void
    {
        DB::beginTransaction();
        $customer = $this->customer();
        $customer->update(['address' => 'No debe persistir']);
        DB::rollBack();

        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('activity_logs', 0);
    }

    public function test_successful_and_failed_logins_and_logout_record_outcomes_without_credentials(): void
    {
        $user = User::factory()->create(['email' => 'privado@example.test', 'password' => 'clave-secreta']);

        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'clave-incorrecta'])->call('authenticate')->assertHasFormErrors(['email']);
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'clave-secreta'])->call('authenticate')->assertHasNoFormErrors();
        $this->post('/logout')->assertRedirect('/');

        $entries = ActivityLog::query()->whereIn('action', ['login.failed', 'login.succeeded', 'logout'])->orderBy('id')->get();
        $this->assertSame(['login.failed', 'login.succeeded', 'logout'], $entries->pluck('action')->all());
        $this->assertNull($entries[0]->actor_id);
        $this->assertNull($entries[0]->actor_id_at_event);
        $this->assertSame($user->id, $entries[0]->subject_id);
        $this->assertSame($user->id, $entries[1]->actor_id);
        $this->assertSame($user->id, $entries[1]->actor_id_at_event);
        foreach ([$user->email, 'clave-incorrecta', 'clave-secreta', $user->password] as $credential) {
            $this->assertStringNotContainsString($credential, $entries->toJson());
        }
    }

    public function test_failed_login_with_unknown_email_records_an_anonymous_attempt_without_credentials(): void
    {
        $email = 'cuenta-inexistente@example.test';
        $password = 'clave-privada-del-intento';

        Livewire::test(Login::class)
            ->fillForm(['email' => $email, 'password' => $password])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('activity_logs', 1);
        $entry = ActivityLog::query()->sole();
        $this->assertSame('login.failed', $entry->action);
        $this->assertNull($entry->actor_id);
        $this->assertNull($entry->actor_id_at_event);
        $this->assertNull($entry->subject_type);
        $this->assertNull($entry->subject_id);
        $this->assertSame([], $entry->changed_fields);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        $this->assertStringNotContainsString($email, $entry->toJson());
        $this->assertStringNotContainsString($password, $entry->toJson());
    }

    public function test_inactive_staff_login_records_a_failed_attempt_without_an_authenticated_actor(): void
    {
        $user = User::factory()->create(['email' => 'inactivo@example.test', 'password' => 'clave-del-inactivo', 'is_active' => false]);
        $entryCount = ActivityLog::query()->count();

        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'clave-del-inactivo'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);

        $this->assertGuest();
        $this->assertDatabaseCount('activity_logs', $entryCount + 1);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'login.succeeded']);
        $entry = ActivityLog::query()->where('action', 'login.failed')->sole();
        $this->assertNull($entry->actor_id);
        $this->assertSame('User', $entry->subject_type);
        $this->assertSame($user->id, $entry->subject_id);
        $this->assertSame([], $entry->changed_fields);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        foreach ([$user->email, 'clave-del-inactivo', $user->password, $user->remember_token] as $credential) {
            $this->assertStringNotContainsString($credential, $entry->toJson());
        }
    }

    public function test_listing_searching_and_viewing_customers_do_not_add_activity(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $customer = $this->customer();
        $entryCount = ActivityLog::query()->count();

        $this->get(CustomerResource::getUrl('index'))->assertOk();
        $this->assertDatabaseCount('activity_logs', $entryCount);

        Livewire::test(ListCustomers::class)->searchTable('Ana')->assertCanSeeTableRecords([$customer]);
        $this->assertDatabaseCount('activity_logs', $entryCount);

        $this->get(CustomerResource::getUrl('view', ['record' => $customer->id]))->assertOk();
        $this->assertDatabaseCount('activity_logs', $entryCount);
    }

    public function test_password_changes_record_field_names_without_passwords_or_tokens(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $user->update(['password' => 'nueva-clave-secreta', 'remember_token' => 'token-secreto']);

        $entry = ActivityLog::query()->where('subject_type', 'User')->where('subject_id', $user->id)->where('action', 'updated')->sole();
        $this->assertSame(['password'], $entry->changed_fields);
        foreach (['nueva-clave-secreta', 'token-secreto', $user->password] as $secret) {
            $this->assertStringNotContainsString($secret, $entry->toJson());
        }
    }

    public function test_only_active_administrators_can_read_the_history_and_no_write_actions_are_exposed(): void
    {
        $url = ActivityLogResource::getUrl('index');
        $this->get($url)->assertRedirect(route('filament.admin.auth.login'));
        $employee = User::factory()->create();
        $this->actingAs($employee)->get($url)->assertForbidden();
        $inactiveAdministrator = User::factory()->create(['role' => 'admin', 'is_active' => false]);
        $this->actingAs($inactiveAdministrator)->get($url)->assertForbidden();
        $administrator = User::factory()->create(['role' => 'admin']);
        $this->actingAs($administrator);
        $customer = $this->customer();
        $customer->update(['first_name' => 'Nombre modificado']);
        $entry = ActivityLog::query()->where('subject_type', 'Customer')->where('action', 'updated')->sole();

        $this->get($url)->assertOk();
        Livewire::test(ManageActivityLogs::class)->filterTable('action', 'updated')
            ->assertCanSeeTableRecords([$entry])->assertCanNotSeeTableRecords(ActivityLog::where('action', 'created')->get())
            ->assertActionDoesNotExist('create')->assertTableActionDoesNotExist('edit')->assertTableActionDoesNotExist('delete');
    }

    private function customer(): Customer
    {
        return Customer::create(['first_name' => 'Ana', 'last_name' => 'Pérez', 'rut' => '123456789', 'email' => 'privado@example.test', 'phone' => '+56 9 1234 5678', 'address' => 'Dirección privada']);
    }
}
