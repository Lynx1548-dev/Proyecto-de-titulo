<?php

namespace App\Filament\Resources\Rentals;

use App\Filament\Resources\Rentals\Pages\ListRentals;
use App\Filament\Resources\Rentals\Pages\RentalHistory;
use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use App\Models\Customer;
use App\Models\Rental;
use App\Services\RentalWorkflow;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class RentalResource extends Resource
{
    protected static ?string $model = Rental::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $navigationLabel = 'Gestión de arriendos';

    protected static ?string $modelLabel = 'arriendo';

    protected static ?string $pluralModelLabel = 'arriendos';

    protected static bool $isGloballySearchable = false;

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('N.º')->sortable(),
            TextColumn::make('customer.first_name')->label('Nombre')->searchable(),
            TextColumn::make('customer.last_name')->label('Apellido')->searchable(),
            // A term of only separators normalizes to '' and would match every RUT, so it adds no condition.
            TextColumn::make('customer.rut')->label('RUT')->searchable(query: fn (Builder $query, string $search): Builder => Customer::normalizeRut($search) === '' ? $query
                : $query->whereHas('customer', fn (Builder $customer): Builder => $customer->whereRaw(
                    "UPPER(REPLACE(REPLACE(REPLACE(rut, '.', ''), '-', ''), ' ', '')) LIKE ? ESCAPE '!'",
                    ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], Customer::normalizeRut($search)).'%'],
                ))),
            TextColumn::make('vehicle.vehicleVersion.vehicleModel.brand.name')->label('Marca')->searchable(),
            TextColumn::make('vehicle.vehicleVersion.vehicleModel.name')->label('Modelo')->searchable(),
            TextColumn::make('vehicle.license_plate')->label('Patente')->searchable(),
            TextColumn::make('start_date')->label('Retiro')->date('d/m/Y')->sortable(),
            TextColumn::make('end_date')->label('Devolución')->date('d/m/Y')->sortable(),
            TextColumn::make('start_time')->label('Hora retiro pactada')->time('H:i')->placeholder('Desconocida'),
            TextColumn::make('end_time')->label('Hora devolución pactada')->time('H:i')->placeholder('Desconocida'),
            TextColumn::make('delivered_at')->label('Entrega real')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))->placeholder('—'),
            TextColumn::make('agreed_daily_rate')->label('Tarifa diaria')->money('CLP'),
            TextColumn::make('status')->label('Estado')->badge()->formatStateUsing(fn (Rental $record) => $record->displayStatus())
                ->color(fn (Rental $record) => $record->isOverdue() ? 'danger' : match ($record->status) {
                    'active' => 'success', 'reserved' => 'warning', default => 'gray'
                }),
            TextColumn::make('returned_at')->label('Finalizado el')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))->placeholder('—'),
            TextColumn::make('cancellation_reason')->label('Motivo de cancelación')->placeholder('—'),
            TextColumn::make('cancelledBy.name')->label('Cancelado por')->placeholder('—'),
            TextColumn::make('cancelled_at')->label('Cancelado el')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))->placeholder('—'),
        ])->recordActions([
            Action::make('start')->label('Registrar entrega')->color('success')->requiresConfirmation()
                ->modalHeading('Registrar entrega del vehículo')
                ->modalDescription('Confirma que el vehículo fue entregado al cliente. El arriendo pasará a activo y se enviará una confirmación.')
                // An already open confirmation must reach the workflow so a late submit shows its rejection.
                ->visible(fn (Rental $record, ListRecords $livewire): bool => $record->canStartToday()
                    || collect($livewire->mountedActions)->contains(fn (array $mounted): bool => $mounted['name'] === 'start'
                        && (string) ($mounted['context']['recordKey'] ?? '') === (string) $record->getKey()))
                ->action(fn (Rental $record) => ReservationRequestResource::runWorkflow(fn () => app(RentalWorkflow::class)->start($record), 'Entrega registrada y arriendo iniciado')),
            Action::make('complete')->label('Finalizar arriendo')->requiresConfirmation()
                ->modalDescription('Confirma que el vehículo fue devuelto. El arriendo pasará al historial.')
                ->visible(fn (Rental $record) => $record->status === 'active')
                ->action(fn (Rental $record) => ReservationRequestResource::runWorkflow(fn () => app(RentalWorkflow::class)->complete($record), 'Arriendo finalizado')),
            Action::make('cancelBeforePickup')->label('Registrar cancelación solicitada')->color('danger')
                ->modalHeading('Registrar solicitud de cancelación')
                ->modalDescription('La reserva se cancelará antes del día de retiro y se notificará al cliente asociado.')
                ->modalSubmitActionLabel('Registrar cancelación')
                ->schema([Textarea::make('reason')->label('Motivo de la solicitud')->required()->maxLength(2000)])
                ->visible(fn (Rental $record): bool => $record->status === 'reserved'
                    && $record->start_date->toDateString() > now(config('app.business_timezone'))->toDateString())
                ->after(fn (Rental $record): Rental => $record->refresh())
                ->action(function (Rental $record, array $data): void {
                    ReservationRequestResource::runWorkflow(
                        function () use ($record, $data): void {
                            app(RentalWorkflow::class)->cancelBeforePickup($record, auth()->id(), $data['reason']);
                        },
                        'Reserva cancelada a solicitud del cliente',
                    );
                }),
            Action::make('closeReservation')->label('Cerrar reserva sin retiro')->color('danger')->requiresConfirmation()
                ->modalDescription('La reserva se cerrará como cancelada y pasará al historial.')
                ->visible(fn (Rental $record) => $record->status === 'reserved' && $record->isOverdue())
                ->action(fn (Rental $record) => ReservationRequestResource::runWorkflow(fn () => app(RentalWorkflow::class)->closeReservation($record), 'Reserva cerrada')),
        ])->defaultSort('id', 'desc');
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
        return ['index' => ListRentals::route('/'), 'history' => RentalHistory::route('/history')];
    }
}
