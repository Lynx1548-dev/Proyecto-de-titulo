<?php

namespace App\Filament\Resources\Vehicles;

use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use App\Models\Vehicle;
use App\Services\VehicleMaintenance;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

class VehicleMaintenanceActions
{
    public static function make(): array
    {
        return [
            Action::make('maintenance')->label('Poner en mantención')->color('warning')
                ->visible(fn (Vehicle $record) => $record->is_active && $record->operationalStatus() === 'Disponible')
                ->schema([
                    TextInput::make('title')->label('Motivo de mantención')->required()->maxLength(150),
                    Textarea::make('description')->label('Detalle')->maxLength(2000),
                    DatePicker::make('end_date')->label('Fecha estimada de término')->minDate(now(config('app.business_timezone'))->toDateString()),
                ])->action(fn (Vehicle $record, array $data) => ReservationRequestResource::runWorkflow(fn () => app(VehicleMaintenance::class)->start($record, auth()->id(), $data), 'Vehículo ingresado a mantención'))
                ->after(fn (Vehicle $record) => $record->refresh()),
            Action::make('completeMaintenance')->label('Finalizar mantención')->requiresConfirmation()
                ->visible(fn (Vehicle $record) => $record->maintenances()->where('status', 'in_progress')->exists())
                ->action(fn (Vehicle $record) => ReservationRequestResource::runWorkflow(fn () => app(VehicleMaintenance::class)->complete($record), 'Mantención finalizada'))
                ->after(fn (Vehicle $record) => $record->refresh()),
        ];
    }
}
