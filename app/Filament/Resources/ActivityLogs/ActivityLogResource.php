<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Resources\ActivityLogs\Pages\ManageActivityLogs;
use App\Models\ActivityLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ActivityLogResource extends Resource
{
    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $recordTitleAttribute = 'action';

    protected static ?string $navigationLabel = 'Registro de actividad';

    protected static ?string $modelLabel = 'registro de actividad';

    protected static ?string $pluralModelLabel = 'registros de actividad';

    protected static ?int $navigationSort = 99;

    protected static bool $isGloballySearchable = false;

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdministrator() ?? false;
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

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('actor');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i:s')->timezone(config('app.business_timezone'))->sortable(),
                TextColumn::make('actor.name')->label('Usuario')->state(fn (ActivityLog $record): string => $record->actor?->name
                    ?? ($record->actor_id_at_event === null ? 'Sistema / no autenticado' : "Cuenta eliminada · ID {$record->actor_id_at_event}")),
                TextColumn::make('action')->label('Acción')->formatStateUsing(fn (string $state): string => static::actions()[$state] ?? $state),
                TextColumn::make('subject_type')->label('Tipo de registro')->formatStateUsing(fn (?string $state): string => static::subjects()[$state] ?? 'Acceso'),
                TextColumn::make('subject_id')->label('ID del registro'),
                TextColumn::make('changed_fields')->label('Campos modificados')->listWithLineBreaks()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('action')->label('Acción')->options(static::actions()),
                SelectFilter::make('subject_type')->label('Tipo de registro')->options(static::subjects()),
            ])
            ->recordActions([])->toolbarActions([])->recordUrl(null)
            ->defaultSort(fn (Builder $query): Builder => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->emptyStateHeading('No hay actividad registrada');
    }

    /** @return array<string, string> */
    private static function actions(): array
    {
        return ['created' => 'Creación', 'updated' => 'Modificación', 'deleted' => 'Baja', 'restored' => 'Restauración',
            'login.succeeded' => 'Acceso correcto', 'login.failed' => 'Acceso fallido', 'logout' => 'Salida'];
    }

    /** @return array<string, string> */
    private static function subjects(): array
    {
        return ['User' => 'Personal', 'Vehicle' => 'Vehículo', 'ReservationRequest' => 'Solicitud', 'Rental' => 'Arriendo',
            'Maintenance' => 'Mantención', 'Customer' => 'Cliente', 'CustomerObservation' => 'Observación',
            'Brand' => 'Marca', 'VehicleCategory' => 'Categoría', 'VehicleModel' => 'Modelo', 'VehicleVersion' => 'Versión'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageActivityLogs::route('/'),
        ];
    }
}
