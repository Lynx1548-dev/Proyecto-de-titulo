<?php

namespace App\Filament\Auth;

use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Notifications\Notification;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use LogicException;
use SensitiveParameter;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    public function request(): void
    {
        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $status = Password::broker(Filament::getAuthPasswordBroker())->sendResetLink(
            $this->getCredentialsFromFormData($this->form->getState()),
            function (CanResetPassword $user, #[SensitiveParameter] string $token): void {
                if (($user instanceof FilamentUser) && ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
                    return;
                }

                if (! $user instanceof Authenticatable || ! method_exists($user, 'notify')) {
                    $userClass = $user::class;

                    throw new LogicException("Model [{$userClass}] cannot receive a password reset notification.");
                }

                $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                $notification->url = Filament::getResetPasswordUrl($token, $user, ['user_id' => $user->getAuthIdentifier()]);
                $user->notify($notification);

                if (class_exists(PasswordResetLinkSent::class)) {
                    event(new PasswordResetLinkSent($user));
                }
            },
        );

        if ($status !== Password::RESET_LINK_SENT) {
            $this->getFailureNotification($status)?->send();

            return;
        }

        $this->getSentNotification($status)?->send();
        $this->form->fill();
    }

    protected function getRateLimitKey($method, $component = null)
    {
        $key = parent::getRateLimitKey($method, $component);

        if ($method !== 'request') {
            return $key;
        }

        $email = $this->data['email'] ?? null;

        return $key.':'.hash('sha256', is_string($email) ? mb_strtolower(trim($email)) : '');
    }

    protected function getFailureNotification(string $status): ?Notification
    {
        $this->form->fill();
        Log::info('Password reset request processed.', ['broker_status' => $status]);

        return $this->getResetLinkNotification();
    }

    protected function getSentNotification(string $status): ?Notification
    {
        Log::info('Password reset request processed.', ['broker_status' => $status]);

        return $this->getResetLinkNotification();
    }

    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        $this->form->fill();
        Log::info('Password reset request processed.', ['broker_status' => 'endpoint_throttled']);

        return $this->getResetLinkNotification();
    }

    private function getResetLinkNotification(): Notification
    {
        return Notification::make()
            ->title('Solicitud recibida')
            ->body('Si el correo corresponde a una cuenta, recibirás instrucciones para restablecer tu contraseña.')
            ->success();
    }
}
