<?php

namespace App\Filament\Auth;

use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Locked;
use SensitiveParameter;

class ResetPassword extends BaseResetPassword
{
    #[Locked]
    public ?int $userId = null;

    public function mount(?string $email = null, #[SensitiveParameter] ?string $token = null): void
    {
        parent::mount($email, $token);

        $userId = request()->query('user_id');
        $this->userId = is_string($userId) && ctype_digit($userId) && (int) $userId > 0
            ? (int) $userId
            : null;
    }

    public function resetPassword(): ?PasswordResetResponse
    {
        if ($this->userId === null) {
            Notification::make()
                ->title(__(Password::INVALID_TOKEN))
                ->body('Solicita un nuevo enlace de recuperación.')
                ->danger()
                ->send();

            return null;
        }

        return parent::resetPassword();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return [...parent::getCredentialsFromFormData($data), 'id' => $this->userId];
    }
}
