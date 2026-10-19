<?php

namespace App\Filament\Auth;

use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class RequestPasswordReset extends BaseRequestPasswordReset
{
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
