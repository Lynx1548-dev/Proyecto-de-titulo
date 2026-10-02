<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;

class EditEmployee extends EditRecord
{
    protected static string $resource = EmployeeResource::class;

    protected static ?string $title = 'Modificar empleado';

    protected function mutateFormDataBeforeFill(array $data): array
    {
        unset($data['password']);

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless(EmployeeResource::canEdit($this->getRecord()), 403);
        unset($data['role'], $data['is_active'], $data['password_confirmation']);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [EmployeeResource::unlinkAction()->after(fn () => $this->redirect(EmployeeResource::getUrl('index')))];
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
        return 'Datos del empleado actualizados';
    }

    protected function getRedirectUrl(): string
    {
        return EmployeeResource::getUrl('index');
    }
}
