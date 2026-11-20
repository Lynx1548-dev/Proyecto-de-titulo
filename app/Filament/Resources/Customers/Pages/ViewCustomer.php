<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCustomer extends ViewRecord
{
    protected static string $resource = CustomerResource::class;

    protected static ?string $title = 'Datos y observaciones del cliente';

    protected static ?string $breadcrumb = 'Ver cliente';

    protected function getHeaderActions(): array
    {
        return [EditAction::make()->label('Modificar datos')];
    }
}
