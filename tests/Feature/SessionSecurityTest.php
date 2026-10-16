<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Http\Middleware\ExpireInactiveSession;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class SessionSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetTestSchema();
        $this->withoutVite();
        config(['session.lifetime' => 5]);
        $this->travelTo(now()->startOfSecond());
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

    public function test_background_requests_do_not_renew_session_and_expire_at_five_minutes(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/test/session-probe')->assertNoContent();
        $initial = session(ExpireInactiveSession::ACTIVITY_KEY);
        $this->travel(299)->seconds();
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
        $this->travel(4)->minutes();
        $this->postJson('/session/activity')->assertNoContent()->assertSessionHas(ExpireInactiveSession::ACTIVITY_KEY, now()->timestamp);
        $this->travel(4)->minutes();
        $this->withHeader('X-Livewire', 'true')->postJson('/session/activity')->assertNoContent();
        $this->travel(1)->minutes();
        $this->postJson('/session/activity')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_expiration_redirects_to_login_and_invalidates_session_data(): void
    {
        $this->actingAs(User::factory()->create());
        $this->withSession([ExpireInactiveSession::ACTIVITY_KEY => now()->subMinutes(5)->timestamp, 'private_data' => 'test-only'])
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
