<?php

namespace Tests\Feature\Auth;

use App\Filament\Auth\Login;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword as ResetPasswordPage;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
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
        $user = User::factory()->create(['password' => 'old-password']);
        $otherUser = User::factory()->create();
        $firstSession = $this->persistAuthenticatedSession($user);
        $secondSession = $this->persistAuthenticatedSession($user);
        $otherSession = $this->persistAuthenticatedSession($otherUser);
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

        $this->withCookie(config('session.cookie'), $firstSession)->get('/profile')->assertRedirect(route('login'));
        $this->withCookie(config('session.cookie'), $secondSession)->get('/admin')->assertRedirect(route('filament.admin.auth.login'));
    }

    public function test_invalid_reset_preserves_database_sessions(): void
    {
        Notification::fake();
        config(['session.driver' => 'database']);
        $user = User::factory()->create(['password' => 'old-password']);
        $sessionId = $this->persistAuthenticatedSession($user);
        $originalHash = $user->password;

        Livewire::test(ResetPasswordPage::class, ['email' => $user->email, 'token' => 'invalid-token'])
            ->fillForm(['password' => 'new-password', 'passwordConfirmation' => 'new-password'])
            ->call('resetPassword');

        $this->assertDatabaseHas('sessions', ['id' => $sessionId, 'user_id' => $user->id]);
        $this->assertSame($originalHash, $user->fresh()->password);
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
