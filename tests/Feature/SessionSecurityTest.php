<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Http\Middleware\ExpireInactiveSession;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class SessionSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['session.lifetime' => 15]);
        $this->travelTo(now()->startOfSecond());
        Route::middleware(['web', 'auth'])->get('/test/session-probe', fn () => response()->noContent());
    }

    public function test_password_assignment_stores_bcrypt_hash_and_verifies_correctly(): void
    {
        $user = User::factory()->create(['password' => '1234']);
        $this->assertNotSame('1234', $user->fresh()->password);
        $this->assertSame('bcrypt', password_get_info($user->fresh()->password)['algoName']);
        $this->assertTrue(Hash::check('1234', $user->fresh()->password));
        $this->assertFalse(Hash::check('incorrecta', $user->fresh()->password));
    }

    public function test_background_requests_do_not_renew_session_and_expire_at_fifteen_minutes(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/test/session-probe')->assertNoContent();
        $initial = session(ExpireInactiveSession::ACTIVITY_KEY);
        $this->travel(899)->seconds();
        $this->withHeader('X-Livewire', 'true')->postJson('/session/activity')->assertNoContent()
            ->assertSessionHas(ExpireInactiveSession::ACTIVITY_KEY, $initial);
        $this->assertAuthenticated();
        $this->travel(1)->seconds();
        $this->postJson('/session/activity')->assertUnauthorized()->assertJsonPath('redirect', route('filament.admin.auth.login'));
        $this->assertGuest();
    }

    public function test_real_user_activity_renews_the_idle_deadline(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/test/session-probe')->assertNoContent();
        $this->travel(14)->minutes();
        $this->postJson('/session/activity')->assertNoContent()->assertSessionHas(ExpireInactiveSession::ACTIVITY_KEY, now()->timestamp);
        $this->travel(14)->minutes();
        $this->withHeader('X-Livewire', 'true')->postJson('/session/activity')->assertNoContent();
        $this->travel(1)->minutes();
        $this->postJson('/session/activity')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_dashboard_is_available_at_fourteen_minutes_and_fifty_nine_seconds(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user)->withSession([ExpireInactiveSession::ACTIVITY_KEY => now()->timestamp]);
        $this->travel(899)->seconds();

        $this->get(route('filament.admin.pages.dashboard'))->assertOk();

        $this->assertAuthenticatedAs($user);
    }

    public function test_dashboard_at_fifteen_minutes_expires_and_invalidates_the_session(): void
    {
        $user = User::factory()->create(['role' => 'employee']);
        $this->actingAs($user)->withSession([
            ExpireInactiveSession::ACTIVITY_KEY => now()->timestamp,
            'private_data' => 'test-only',
        ]);
        $this->travel(900)->seconds();

        $this->get(route('filament.admin.pages.dashboard'))
            ->assertRedirect(route('filament.admin.auth.login'))
            ->assertSessionMissing('private_data');

        $this->assertGuest();
    }

    public function test_login_and_password_recovery_remain_available_to_guests(): void
    {
        $this->get(route('filament.admin.auth.login'))->assertOk();
        $this->get(route('filament.admin.auth.password-reset.request'))->assertOk();
    }

    public function test_expiration_middleware_is_not_persistent_for_livewire_requests(): void
    {
        $this->assertNotContains(ExpireInactiveSession::class, Livewire::getPersistentMiddleware());
    }

    public function test_expiration_redirects_to_login_and_invalidates_session_data(): void
    {
        $this->actingAs(User::factory()->create());
        $this->withSession([ExpireInactiveSession::ACTIVITY_KEY => now()->subMinutes(15)->timestamp, 'private_data' => 'test-only'])
            ->get('/test/session-probe')->assertRedirect('/admin/login')->assertSessionMissing('private_data')
            ->assertSessionHas('status', 'Tu sesión expiró por inactividad. Vuelve a iniciar sesión.');
        $this->assertGuest();
    }

    public function test_browser_idle_logout_invalidates_the_authenticated_session(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/session/idle-logout')->assertNoContent();
        $this->assertGuest();
        $this->postJson('/session/activity')->assertUnauthorized();
    }

    public function test_filament_login_does_not_allow_remember_me_to_bypass_idle_expiration(): void
    {
        $user = User::factory()->create(['password' => '1234', 'remember_token' => null]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => '1234', 'remember' => true])
            ->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->remember_token);
    }
}
