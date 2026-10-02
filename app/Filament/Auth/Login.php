<?php

namespace App\Filament\Auth;

use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Support\Htmlable;

class Login extends \Filament\Auth\Pages\Login
{
    protected function getRememberFormComponent(): Component
    {
        return parent::getRememberFormComponent()->hidden()->dehydrated(false);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return session('status') ?? parent::getSubheading();
    }
}
