<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\EmployeeManagement;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class EmployeesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
    }

    public function test_edit_page_returns_404_for_malformed_employee_ids(): void
    {
        $employee = User::factory()->create(['role' => 'employee', 'is_active' => true]);

        foreach (['abc', '9223372036854775808'] as $malformedId) {
            $this->get('/admin/employees/'.$malformedId.'/edit')->assertNotFound();
        }
        $this->get('/admin/employees/'.$employee->id.'/edit')->assertOk();
    }

    public function test_administrator_can_create_employee_without_profile_photo(): void
    {
        $this->freezeTime();
        Livewire::test(CreateEmployee::class)->fillForm([
            'name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com',
            'password' => 'empleado123', 'password_confirmation' => 'empleado123',
        ])->call('create')->assertHasNoFormErrors()->assertRedirect(EmployeeResource::getUrl('index'));
        $employee = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('employee', $employee->role);
        $this->assertTrue($employee->is_active);
        $this->assertSame('Pérez', $employee->last_name);
        $this->assertTrue(Hash::check('empleado123', $employee->password));
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'User', 'subject_id' => $employee->id, 'action' => 'created',
            'actor_id' => auth()->id(), 'created_at' => now()->toDateTimeString(),
        ]);
        $entry = ActivityLog::query()->where('subject_type', 'User')->where('subject_id', $employee->id)->sole();
        foreach (['ana@example.com', 'empleado123', $employee->password] as $credential) {
            $this->assertStringNotContainsString($credential, $entry->toJson());
        }
    }

    public function test_edit_preserves_password_when_blank_and_can_replace_it(): void
    {
        $this->freezeTime();
        $employee = User::factory()->create(['last_name' => 'Pérez']);
        $originalPassword = $employee->password;
        Livewire::test(EditEmployee::class, ['record' => $employee->id])
            ->fillForm(['name' => 'Ana María', 'password' => '', 'password_confirmation' => ''])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('Ana María', $employee->fresh()->name);
        $this->assertSame($originalPassword, $employee->fresh()->password);
        $nameEntry = ActivityLog::query()->where('subject_type', 'User')->where('subject_id', $employee->id)->where('action', 'updated')->sole();
        $this->assertSame(auth()->id(), $nameEntry->actor_id);
        $this->assertSame(['name'], $nameEntry->changed_fields);
        $this->assertSame(now()->timestamp, $nameEntry->created_at->timestamp);
        Livewire::test(EditEmployee::class, ['record' => $employee->id])
            ->fillForm(['password' => 'nueva12345', 'password_confirmation' => 'nueva12345'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('nueva12345', $employee->fresh()->password));
        $passwordEntry = ActivityLog::query()->where('subject_type', 'User')->where('subject_id', $employee->id)->where('action', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(auth()->id(), $passwordEntry->actor_id);
        $this->assertSame(['password'], $passwordEntry->changed_fields);
        $this->assertSame(now()->timestamp, $passwordEntry->created_at->timestamp);
        foreach (['nueva12345', $employee->fresh()->password] as $credential) {
            $this->assertStringNotContainsString($credential, $passwordEntry->toJson());
        }
    }

    public function test_duplicate_email_and_password_confirmation_are_validated(): void
    {
        $employee = User::factory()->create();
        Livewire::test(CreateEmployee::class)->fillForm([
            'name' => 'Ana', 'last_name' => 'Pérez', 'email' => strtoupper($employee->email),
            'password' => 'empleado123', 'password_confirmation' => 'diferente123',
        ])->call('create')->assertHasFormErrors([
            'email' => 'El valor de correo electrónico ya está en uso.',
            'password' => 'La confirmación del campo contraseña no coincide.',
        ]);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_search_finds_employees_by_name_surname_and_email_and_excludes_admins(): void
    {
        $employee = User::factory()->create(['name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com']);
        $other = User::factory()->create(['name' => 'Juan', 'last_name' => 'Soto', 'email' => 'other.employee@example.test']);
        foreach (['ANA', 'pérez', 'ANA@EXAMPLE.COM', 'ana pérez'] as $search) {
            Livewire::test(ListEmployees::class)->searchTable($search)
                ->assertCanSeeTableRecords([$employee])->assertCanNotSeeTableRecords([$other, auth()->user()]);
        }
    }

    public function test_unlink_preserves_record_and_blocks_existing_session_and_login(): void
    {
        $this->freezeTime();
        $employee = User::factory()->create(['last_name' => 'Pérez', 'password' => 'empleado123']);
        Livewire::test(ListEmployees::class)->callTableAction('unlink', $employee)->assertHasNoActionErrors();
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'User', 'subject_id' => $employee->id, 'action' => 'updated',
            'actor_id' => auth()->id(), 'created_at' => now()->toDateTimeString(),
        ]);
        $entry = ActivityLog::query()->where('subject_type', 'User')->where('subject_id', $employee->id)->where('action', 'updated')->sole();
        $this->assertSame(['is_active'], $entry->changed_fields);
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
        $otherEmployee = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'employee-session', 'user_id' => $employee->id, 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => 'other-employee-session', 'user_id' => $otherEmployee->id, 'payload' => '', 'last_activity' => now()->timestamp],
        ]);
        config(['session.driver' => 'database']);
        app(EmployeeManagement::class)->unlink($employee);
        $this->assertDatabaseMissing('sessions', ['user_id' => $employee->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'other-employee-session', 'user_id' => $otherEmployee->id]);
        $this->assertNull($employee->fresh()->remember_token);
    }

    public function test_unlink_revokes_employee_cookie_and_rejects_protected_routes(): void
    {
        $administrator = auth()->user();
        config(['session.driver' => 'database']);
        Route::middleware('web')->get('/test/session-as/{user}', function (Request $request, User $user) {
            $request->session()->flush();
            Auth::login($user);

            return response()->noContent();
        });
        Route::middleware('web')->get('/test/session-identity', fn () => response()->json(['user_id' => Auth::id()]));

        $employee = User::factory()->create();
        $cookieName = config('session.cookie');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $employeeSession = $this->get('/test/session-as/'.$employee->id)->assertNoContent()->getCookie($cookieName)->getValue();
        $this->assertDatabaseHas('sessions', ['id' => $employeeSession, 'user_id' => $employee->id]);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $this->withCookie($cookieName, $employeeSession)->get('/admin')->assertOk();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $this->withCookie($cookieName, $employeeSession)->get('/test/session-identity')->assertJsonPath('user_id', $employee->id);

        $this->actingAs($administrator);
        app(EmployeeManagement::class)->unlink($employee);
        $this->assertDatabaseMissing('sessions', ['user_id' => $employee->id]);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();

        $this->withCookie($cookieName, $employeeSession)->get('/test/session-identity')->assertJsonPath('user_id', null);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $this->withCookie($cookieName, $employeeSession)->get('/admin')->assertRedirect('/admin/login');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $this->withCookie($cookieName, $employeeSession)->patch('/profile', [
            'name' => $employee->name,
            'email' => $employee->email,
        ])->assertRedirect('/login');
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'is_active' => false]);
    }

    public function test_real_livewire_page_rejects_update_after_administrator_is_deactivated(): void
    {
        config(['session.driver' => 'database']);
        Route::middleware('web')->get('/test/session-as/{user}', function (Request $request, User $user) {
            $request->session()->flush();
            Auth::login($user);

            return response()->noContent();
        });

        $administrator = User::factory()->create(['role' => 'admin']);
        $employee = User::factory()->create(['name' => 'Ana']);
        $cookieName = config('session.cookie');
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $sessionCookie = $this->get('/test/session-as/'.$administrator->id)->assertNoContent()->getCookie($cookieName)->getValue();
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $page = $this->withCookie($cookieName, $sessionCookie)->get('/admin/employees/'.$employee->id.'/edit')->assertOk();
        $sessionCookie = $page->getCookie($cookieName)->getValue();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches));
        $snapshot = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $this->assertIsArray(json_decode($snapshot, true));
        $csrfToken = csrf_token();

        $administrator->update(['is_active' => false]);
        app('session')->forgetDrivers();
        app()->forgetInstance('session.store');
        Auth::forgetGuards();
        $response = $this->withCredentials()->withCookie($cookieName, $sessionCookie)
            ->postJson(EndpointResolver::updatePath(), [
                'components' => [[
                    'snapshot' => $snapshot,
                    'updates' => [],
                    'calls' => [['method' => 'save', 'params' => [], 'path' => '']],
                ]],
            ], ['X-Livewire' => 'true', 'X-CSRF-TOKEN' => $csrfToken]);
        $this->assertSame(403, $response->getStatusCode(), $response->getContent());
        $this->assertDatabaseHas('users', ['id' => $employee->id, 'name' => 'Ana']);
    }

    public function test_employee_cannot_see_navigation_or_access_management_urls(): void
    {
        $employee = User::factory()->create();
        $this->actingAs($employee);
        $this->assertFalse(EmployeeResource::canAccess());
        $navigationLabels = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())->map(fn ($item) => $item->getLabel())->all();
        $this->assertNotContains('Gestionar empleados', $navigationLabels);
        foreach (['/admin/employees', '/admin/employees/create', '/admin/employees/'.$employee->id.'/edit', '/register'] as $url) {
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

    public function test_active_business_roles_can_open_shared_panel_sections(): void
    {
        $paths = [
            '/admin', '/admin/customers', '/admin/maintenances', '/admin/rentals',
            '/admin/reservation-requests', '/admin/reportes-estadisticos', '/admin/vehicles',
        ];

        foreach (['admin', 'employee'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));
            $navigationLabels = collect(Filament::getNavigation())->flatMap(fn ($group) => $group->getItems())->map(fn ($item) => $item->getLabel())->all();
            $operationalNavigationLabels = array_values(array_filter($navigationLabels, fn (string $label): bool => $label !== Dashboard::getNavigationLabel()));
            $this->assertSame('Solicitudes de arriendo', $operationalNavigationLabels[0]);

            foreach ($paths as $path) {
                $this->get($path)->assertOk();
            }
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
