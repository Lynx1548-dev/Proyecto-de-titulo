<?php

namespace App\Filament\Resources\Maintenances\Pages;

use App\Filament\Resources\Maintenances\MaintenanceResource;
use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use App\Models\Vehicle;
use App\Services\VehicleMaintenance;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListMaintenances extends ListRecords
{
    protected static string $resource = MaintenanceResource::class;

    protected static ?string $title = 'Mantenimiento';

    public function getSubheading(): ?string
    {
        return 'Calendariza mantenciones. Recibirás un aviso desde tres días antes y el vehículo pasará a mantención al llegar la fecha programada.';
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['scheduled', 'in_progress']))
            ->emptyStateHeading('No tienes mantenciones pendientes')->emptyStateDescription('Puedes calendarizar una con el botón Programar mantención.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('history')->label('Historial de mantenimientos')->url(MaintenanceResource::getUrl('history')),
            Action::make('schedule')->label('Programar mantención')->schema([
                Select::make('vehicle_id')->label('Vehículo')->required()->searchable()->options(fn () => Vehicle::query()->where('is_active', true)->with('vehicleVersion.vehicleModel.brand')->get()->mapWithKeys(fn (Vehicle $vehicle) => [$vehicle->id => trim($vehicle->license_plate.' · '.$vehicle->vehicleVersion?->vehicleModel?->brand?->name.' '.$vehicle->vehicleVersion?->vehicleModel?->name)])->all()),
                TextInput::make('title')->label('Título')->required()->maxLength(150),
                Textarea::make('description')->label('Descripción')->required()->maxLength(5000),
                DatePicker::make('due_on')->label('Fecha programada')->required()->minDate(now(config('app.business_timezone'))->toDateString()),
            ])->modalSubmitActionLabel('Programar mantención')
                ->action(fn (array $data) => ReservationRequestResource::runWorkflow(fn () => app(VehicleMaintenance::class)->schedule(auth()->id(), $data), 'Mantenimiento programado')),
        ];
    }
}
