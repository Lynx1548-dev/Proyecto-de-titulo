<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\User;
use App\Services\EmployeeManagement;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EmployeesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetTestSchema();
        $this->withoutVite();
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('last_name', 150)->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('employee');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('payload')->nullable();
            $table->integer('last_activity')->nullable();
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
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
    }

    public function test_administrator_can_create_employee_without_profile_photo(): void
    {
        Livewire::test(CreateEmployee::class)->fillForm([
            'name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com',
            'password' => 'empleado123', 'password_confirmation' => 'empleado123',
        ])->call('create')->assertHasNoFormErrors()->assertRedirect(EmployeeResource::getUrl('index'));
        $employee = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('employee', $employee->role);
        $this->assertTrue($employee->is_active);
        $this->assertSame('Pérez', $employee->last_name);
        $this->assertTrue(Hash::check('empleado123', $employee->password));
    }

    public function test_edit_preserves_password_when_blank_and_can_replace_it(): void
    {
        $employee = User::factory()->create(['last_name' => 'Pérez']);
        $originalPassword = $employee->password;
        Livewire::test(EditEmployee::class, ['record' => $employee->id])
            ->fillForm(['name' => 'Ana María', 'password' => '', 'password_confirmation' => ''])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Ana María', $employee->fresh()->name);
        $this->assertSame($originalPassword, $employee->fresh()->password);
        Livewire::test(EditEmployee::class, ['record' => $employee->id])
            ->fillForm(['password' => 'nueva12345', 'password_confirmation' => 'nueva12345'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('nueva12345', $employee->fresh()->password));
    }

    public function test_duplicate_email_and_password_confirmation_are_validated(): void
    {
        $employee = User::factory()->create();
        Livewire::test(CreateEmployee::class)->fillForm([
            'name' => 'Ana', 'last_name' => 'Pérez', 'email' => strtoupper($employee->email),
            'password' => 'empleado123', 'password_confirmation' => 'diferente123',
        ])->call('create')->assertHasFormErrors(['email', 'password']);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_search_finds_employees_by_name_surname_and_email_and_excludes_admins(): void
    {
        $employee = User::factory()->create(['name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com']);
        $other = User::factory()->create(['name' => 'Juan', 'last_name' => 'Soto']);
        foreach (['ANA', 'pérez', 'ANA@EXAMPLE.COM', 'ana pérez'] as $search) {
            Livewire::test(ListEmployees::class)->searchTable($search)
                ->assertCanSeeTableRecords([$employee])->assertCanNotSeeTableRecords([$other, auth()->user()]);
        }
    }

    public function test_unlink_preserves_record_and_blocks_existing_session_and_login(): void
    {
        $employee = User::factory()->create(['last_name' => 'Pérez', 'password' => 'empleado123']);
        Livewire::test(ListEmployees::class)->callTableAction('unlink', $employee)->assertHasNoActionErrors();
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'is_active' => false, 'role' => 'employee']);
        $this->assertFalse($employee->fresh()->canAccessPanel(Filament::getPanel('admin')));
        $this->actingAs($employee->fresh())->get('/admin')->assertForbidden();
        auth()->logout();
        Livewire::test(Login::class)->fillForm(['email' => $employee->email, 'password' => 'empleado123'])
            ->call('authenticate')->assertHasFormErrors(['email']);
        $this->assertGuest();
    }

    public function test_unlink_revokes_database_sessions_and_remember_token(): void
    {
        $employee = User::factory()->create(['remember_token' => 'remember-me']);
        DB::table('sessions')->insert(['id' => 'employee-session', 'user_id' => $employee->id]);
        config(['session.driver' => 'database']);
        app(EmployeeManagement::class)->unlink($employee);
        $this->assertDatabaseMissing('sessions', ['user_id' => $employee->id]);
        $this->assertNull($employee->fresh()->remember_token);
    }

    public function test_employee_cannot_see_navigation_or_access_management_urls(): void
    {
        $employee = User::factory()->create();
        $this->actingAs($employee);
        $this->assertFalse(EmployeeResource::canAccess());
        $navigationLabels = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())->map(fn ($item) => $item->getLabel())->all();
        $this->assertNotContains('Gestionar empleados', $navigationLabels);
        foreach (['/admin/employees', '/admin/employees/create', '/admin/employees/'.$employee->id.'/edit', '/dashboard/registrar-empleado', '/dashboard/modificar-empleado/'.$employee->id, '/register'] as $url) {
            $this->get($url)->assertForbidden();
        }
        Livewire::test(CreateEmployee::class)->assertForbidden();
        Livewire::test(EditEmployee::class, ['record' => $employee->id])->assertForbidden();
    }

    public function test_guests_and_inactive_staff_cannot_open_panel_sections_directly(): void
    {
        $paths = [
            '/admin', '/admin/customers', '/admin/employees', '/admin/maintenances',
            '/admin/rentals', '/admin/reservation-requests', '/admin/reportes-estadisticos', '/admin/vehicles',
        ];

        auth()->logout();
        foreach ($paths as $path) {
            $this->get($path)->assertRedirect('/admin/login');
        }

        $this->actingAs(User::factory()->create(['is_active' => false]));
        foreach ($paths as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    public function test_administrator_accounts_cannot_be_edited_or_unlinked_in_this_section(): void
    {
        $admin = auth()->user();
        $this->assertFalse(EmployeeResource::canEdit($admin));
        $this->get('/admin/employees/'.$admin->id.'/edit')->assertNotFound();
        $this->expectException(HttpException::class);
        app(EmployeeManagement::class)->unlink($admin);
    }

    public function test_public_registration_cannot_create_employee_accounts(): void
    {
        auth()->logout();
        $this->get('/register')->assertRedirect('/login');
        $this->post('/register', ['name' => 'Usuario', 'email' => 'nuevo@example.com', 'password' => 'empleado123', 'password_confirmation' => 'empleado123'])
            ->assertStatus(405);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_administrator_can_open_all_employee_pages(): void
    {
        $employee = User::factory()->create(['last_name' => 'Pérez']);
        foreach (['/admin/employees', '/admin/employees/create', '/admin/employees/'.$employee->id.'/edit'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_authorization_is_rechecked_when_livewire_form_is_submitted(): void
    {
        $employee = User::factory()->create(['name' => 'Ana', 'last_name' => 'Pérez']);
        $component = Livewire::test(EditEmployee::class, ['record' => $employee->id])->fillForm(['name' => 'Cambio no autorizado']);
        auth()->user()->update(['role' => 'employee']);
        $component->call('save')->assertForbidden();
        $this->assertSame('Ana', $employee->fresh()->name);
    }
}
