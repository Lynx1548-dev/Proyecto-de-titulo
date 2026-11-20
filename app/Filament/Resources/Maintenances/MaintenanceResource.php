<?php

namespace App\Filament\Resources\Maintenances;

use App\Filament\Resources\Maintenances\Pages\ListMaintenances;
use App\Filament\Resources\Maintenances\Pages\MaintenanceHistory;
use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use App\Models\Maintenance;
use App\Services\VehicleMaintenance;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class MaintenanceResource extends Resource
{
    protected static ?string $model = Maintenance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static ?string $navigationLabel = 'Mantenimiento';

    protected static ?string $modelLabel = 'mantenimiento';

    protected static ?string $pluralModelLabel = 'mantenimientos';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('vehicle.license_plate')->label('Patente')->searchable(query: fn ($query, string $search) => $query->whereHas('vehicle', fn ($vehicle) => $vehicle->search($search))),
            TextColumn::make('vehicle.vehicleVersion.vehicleModel.brand.name')->label('Marca'),
            TextColumn::make('vehicle.vehicleVersion.vehicleModel.name')->label('Modelo'),
            TextColumn::make('title')->label('Mantenimiento')->searchable()->wrap(),
            TextColumn::make('description')->label('Descripción')->searchable()->wrap()->limit(100)->placeholder('—'),
            TextColumn::make('due_on')->label('Fecha programada')->date('d/m/Y')->sortable(),
            TextColumn::make('status')->label('Estado')->badge()->formatStateUsing(fn (Maintenance $record) => $record->displayStatus())
                ->color(fn (Maintenance $record) => match ($record->displayStatus()) {
                    'Próxima', 'Pendiente' => 'warning', 'En curso' => 'info', 'Realizada' => 'success', default => 'gray',
                }),
            TextColumn::make('started_at')->label('Inicio')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('completed_at')->label('Finalización')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
        ])->recordActions([
            Action::make('complete')->label('Finalizar mantención')->color('success')->requiresConfirmation()
                ->visible(fn (Maintenance $record) => $record->status === 'in_progress')
                ->action(fn (Maintenance $record) => ReservationRequestResource::runWorkflow(fn () => app(VehicleMaintenance::class)->complete($record->vehicle, $record), 'Mantención finalizada')),
            Action::make('cancel')->label('Cancelar mantenimiento')->color('danger')->requiresConfirmation()
                ->visible(fn (Maintenance $record) => $record->status === 'scheduled')
                ->action(fn (Maintenance $record) => ReservationRequestResource::runWorkflow(fn () => app(VehicleMaintenance::class)->cancel($record), 'Mantenimiento cancelado')),
        ])->defaultSort('due_on', 'asc')->searchPlaceholder('Buscar por patente, marca, modelo o mantenimiento');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListMaintenances::route('/'), 'history' => MaintenanceHistory::route('/history')];
    }
}
