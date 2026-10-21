<?php

namespace Tests\Feature\Auth;

use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\ResetPassword as ResetPasswordPage;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_password_reset_screen_is_available_from_the_filament_login(): void
    {
        $this->get('/forgot-password')->assertRedirect(route('filament.admin.auth.password-reset.request'));
        $this->get(route('filament.admin.auth.password-reset.request'))->assertOk();
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_reset_link_response_is_uniform_for_sent_missing_and_throttled_emails(): void
    {
        Notification::fake();
        $this->travelTo('2026-10-17 12:00:00');
        $user = User::factory()->create();
        $expectedNotification = $this->expectedResetLinkNotification();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request')
            ->assertNotified($expectedNotification);

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'missing@example.com'])
            ->call('request')
            ->assertNotified($expectedNotification);

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request')
            ->assertNotified($expectedNotification);

        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);
        Notification::assertCount(1);
        $this->travelBack();
    }

    public function test_malformed_reset_email_keeps_a_useful_validation_error(): void
    {
        Notification::fake();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => 'not-an-email'])
            ->call('request')
            ->assertHasFormErrors(['email' => 'email'])
            ->assertNotNotified();

        Notification::assertNothingSent();
    }

    public function test_reset_request_limit_is_scoped_to_ip_and_email_and_keeps_broker_throttle(): void
    {
        Notification::fake();
        $this->travelTo('2026-10-17 12:00:00');
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $expectedNotification = $this->expectedResetLinkNotification();

        foreach (range(1, 3) as $attempt) {
            Livewire::test(RequestPasswordReset::class)
                ->fillForm(['email' => $firstUser->email])
                ->call('request')
                ->assertNotified($expectedNotification);
        }

        $this->assertTrue(RateLimiter::tooManyAttempts($this->resetRequestRateLimitKey($firstUser->email), 2));
        $this->assertFalse(RateLimiter::tooManyAttempts($this->resetRequestRateLimitKey($secondUser->email), 2));

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $secondUser->email])
            ->call('request')
            ->assertNotified($expectedNotification);

        Notification::assertSentToTimes($firstUser, ResetPasswordNotification::class, 1);
        Notification::assertSentToTimes($secondUser, ResetPasswordNotification::class, 1);

        $this->travel(61)->seconds();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $firstUser->email])
            ->call('request')
            ->assertNotified($expectedNotification);

        Notification::assertSentToTimes($firstUser, ResetPasswordNotification::class, 2);
        $this->travelBack();
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification): bool {
            $this->get($notification->url)->assertOk();

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $rememberToken = $user->remember_token;

        Livewire::test(RequestPasswordReset::class)
            ->fillForm(['email' => $user->email])
            ->call('request');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user): bool {
            Livewire::test(ResetPasswordPage::class, ['email' => $user->email, 'token' => $notification->token])
                ->fillForm(['password' => 'new-password', 'passwordConfirmation' => 'new-password'])
                ->call('resetPassword')
                ->assertRedirect(route('filament.admin.auth.login'));

            return true;
        });

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertNotSame($rememberToken, $user->fresh()->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        Livewire::test(Login::class)->fillForm(['email' => $user->email, 'password' => 'new-password'])
            ->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_valid_reset_revokes_old_sessions_without_affecting_other_users(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => 'old-password', 'role' => 'admin', 'is_active' => true]);
        $otherUser = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $firstSession = $this->persistAuthenticatedSession($user);
        $secondSession = $this->persistAuthenticatedSession($user);
        $otherSession = $this->persistAuthenticatedSession($otherUser);
        $this->getAdminWithSession($firstSession)->assertOk();
        $this->getAdminWithSession($secondSession)->assertOk();
        $this->getAdminWithSession($otherSession)->assertOk();
        $this->assertInstanceOf(DatabaseSessionHandler::class, app('session')->driver()->getHandler());
        $this->assertDatabaseHas('sessions', ['id' => $firstSession, 'user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => $secondSession, 'user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => $otherSession, 'user_id' => $otherUser->id]);
        $token = Password::broker()->createToken($user);

        Livewire::test(ResetPasswordPage::class, ['email' => $user->email, 'token' => $token])
            ->fillForm(['password' => 'new-password', 'passwordConfirmation' => 'new-password'])
            ->call('resetPassword')
            ->assertRedirect(route('filament.admin.auth.login'));

        $this->assertDatabaseMissing('sessions', ['id' => $firstSession]);
        $this->assertDatabaseMissing('sessions', ['id' => $secondSession]);
        $this->assertDatabaseHas('sessions', ['id' => $otherSession, 'user_id' => $otherUser->id]);

        $this->getAdminWithSession($firstSession)->assertRedirect(route('filament.admin.auth.login'));
        $this->getAdminWithSession($secondSession)->assertRedirect(route('filament.admin.auth.login'));
        $this->getAdminWithSession($otherSession)->assertOk();
    }

    public function test_invalid_reset_preserves_database_sessions(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => 'old-password', 'role' => 'admin', 'is_active' => true]);
        $sessionId = $this->persistAuthenticatedSession($user);
        $originalHash = $user->password;
        $this->getAdminWithSession($sessionId)->assertOk();

        Livewire::test(ResetPasswordPage::class, ['email' => $user->email, 'token' => 'invalid-token'])
            ->fillForm(['password' => 'new-password', 'passwordConfirmation' => 'new-password'])
            ->call('resetPassword');

        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $user->id]);
        $this->assertSame($originalHash, $user->fresh()->password);
        $this->getAdminWithSession($sessionId)->assertOk();
    }

    private function getAdminWithSession(string $sessionId): TestResponse
    {
        $this->resetHttpSessionState();

        try {
            return $this->withCookie(config('session.cookie'), $sessionId)->get('/admin');
        } finally {
            $this->resetHttpSessionState();
        }
    }

    private function resetHttpSessionState(): void
    {
        $sessionManager = app('session');
        $sessionManager->forgetDrivers();
        app()->instance('session.store', $sessionManager->driver());
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');

    }

    private function expectedResetLinkNotification(): FilamentNotification
    {
        return FilamentNotification::make()
            ->title('Solicitud recibida')
            ->body('Si el correo corresponde a una cuenta, recibirás instrucciones para restablecer tu contraseña.')
            ->success();
    }

    private function resetRequestRateLimitKey(string $email): string
    {
        return 'livewire-rate-limiter:'.sha1(RequestPasswordReset::class.'|request|'.request()->ip())
            .':'.hash('sha256', mb_strtolower(trim($email)));
    }

    private function persistAuthenticatedSession(User $user): string
    {
        $sessionManager = app('session');
        $sessionManager->forgetDrivers();
        $session = $sessionManager->driver();
        app()->instance('session.store', $session);
        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');

        $session->start();
        Auth::guard('web')->login($user);
        $session->save();
        $sessionId = $session->getId();

        Auth::forgetGuards();
        app()->forgetInstance('auth.driver');
        $sessionManager->forgetDrivers();
        app()->instance('session.store', $sessionManager->driver());

        return $sessionId;
    }
}
