<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;
use SensitiveParameter;

class EditProfile extends BaseEditProfile
{
    protected function getNameFormComponent(): Component
    {
        return parent::getNameFormComponent()->maxLength(150);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->rule('lowercase');
    }

    protected function handleRecordUpdate(Model $record, #[SensitiveParameter] array $data): Model
    {
        if ($record->email !== $data['email']) {
            $record->email_verified_at = null;
        }

        return parent::handleRecordUpdate($record, $data);
    }
}
