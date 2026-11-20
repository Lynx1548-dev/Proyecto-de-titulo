<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected static ?string $title = 'Modificar cliente';

    protected function getHeaderActions(): array
    {
        return [CustomerResource::deleteAction()];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Guardar cambios');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Cancelar');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Datos del cliente actualizados';
    }

    protected function getRedirectUrl(): string
    {
        return CustomerResource::getUrl('index');
    }
}
