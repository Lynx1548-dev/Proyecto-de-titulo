<?php

namespace App\Filament\Resources\ReservationRequests;

use App\Filament\Resources\ReservationRequests\Pages\ListReservationRequests;
use App\Filament\Resources\ReservationRequests\Pages\ReservationRequestHistory;
use App\Filament\Resources\ReservationRequests\Pages\ViewReservationRequest;
use App\Models\Customer;
use App\Models\ReservationRequest;
use App\Services\RentalWorkflow;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ReservationRequestResource extends Resource
{
    protected static ?string $model = ReservationRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'Solicitudes de arriendo';

    protected static ?int $navigationSort = -2;

    protected static ?string $modelLabel = 'solicitud de arriendo';

    protected static ?string $pluralModelLabel = 'solicitudes de arriendo';

    protected static ?string $recordTitleAttribute = 'contact_first_name';

    protected static bool $isGloballySearchable = false;

    private const STATUSES = ['pending' => 'Pendiente', 'approved' => 'Aprobada', 'rejected' => 'Rechazada'];

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label('N.º')->sortable(),
            TextColumn::make('contact_first_name')->label('Nombre')->searchable()->sortable(),
            TextColumn::make('contact_last_name')->label('Apellido')->searchable(),
            // A term of only separators normalizes to '' and would match every RUT, so it adds no condition.
            TextColumn::make('contact_rut')->label('RUT')->searchable(query: fn (Builder $query, string $search): Builder => Customer::normalizeRut($search) === '' ? $query
                : $query->whereRaw("contact_rut LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], Customer::normalizeRut($search)).'%'])),
            TextColumn::make('vehicle.vehicleVersion.vehicleModel.brand.name')->label('Marca')->searchable(),
            TextColumn::make('vehicle.vehicleVersion.vehicleModel.name')->label('Modelo')->searchable(),
            TextColumn::make('vehicle.license_plate')->label('Patente')->searchable(),
            TextColumn::make('start_date')->label('Retiro')->date('d/m/Y')->sortable(),
            TextColumn::make('end_date')->label('Devolución')->date('d/m/Y')->sortable(),
            TextColumn::make('start_time')->label('Hora retiro pactada')->time('H:i')->placeholder('Desconocida'),
            TextColumn::make('end_time')->label('Hora devolución pactada')->time('H:i')->placeholder('Desconocida'),
            TextColumn::make('estimated_amount')->label('Monto estimado')
                ->state(fn (ReservationRequest $record): float => $record->estimatedAmount())->money('CLP'),
            TextColumn::make('status')->label('Estado')->badge()->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                ->color(fn (string $state) => match ($state) {
                    'approved' => 'success', 'rejected' => 'danger', default => 'warning'
                }),
            TextColumn::make('resolution_source')->label('Origen de resolución')->formatStateUsing(fn (?string $state) => match ($state) {
                'manual' => 'Manual', 'automatic_timeout' => 'Automática (plazo)', default => '—'
            }),
            TextColumn::make('created_at')->label('Recibida')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))->sortable(),
        ])->filters([SelectFilter::make('status')->label('Estado')->options(self::STATUSES)])
            ->recordActions([ViewAction::make()->label('Ver solicitud'), ...self::workflowActions()])->defaultSort('id', 'desc');
    }

    public static function workflowActions(): array
    {
        return [
            Action::make('approve')->label('Aceptar')->color('success')->requiresConfirmation()
                ->modalHeading('Aceptar solicitud')->modalDescription('Se creará el arriendo y se confirmará la disponibilidad del vehículo.')
                ->visible(fn (ReservationRequest $record) => $record->status === 'pending')
                ->after(fn (ReservationRequest $record) => $record->refresh())
                ->action(fn (ReservationRequest $record) => self::runWorkflow(fn () => app(RentalWorkflow::class)->approve($record, auth()->id()), 'Solicitud aceptada y arriendo creado')),
            Action::make('reject')->label('Rechazar')->color('danger')->requiresConfirmation()
                ->visible(fn (ReservationRequest $record) => $record->status === 'pending')
                ->after(fn (ReservationRequest $record) => $record->refresh())
                ->schema([Textarea::make('reason')->label('Motivo de rechazo')->required()->maxLength(2000)])
                ->action(fn (ReservationRequest $record, array $data) => self::runWorkflow(fn () => app(RentalWorkflow::class)->reject($record, auth()->id(), $data['reason']), 'Solicitud rechazada')),
        ];
    }

    public static function runWorkflow(\Closure $operation, string $message): void
    {
        try {
            $operation();
            Notification::make()->success()->title($message)->send();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('No se pudo completar la acción')->body(collect($exception->errors())->flatten()->first())->send();
        }
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Datos del solicitante')->columns(2)->schema([
                TextEntry::make('contact_first_name')->label('Nombre'), TextEntry::make('contact_last_name')->label('Apellido'),
                TextEntry::make('contact_rut')->label('RUT'), TextEntry::make('contact_email')->label('Correo electrónico'),
                TextEntry::make('contact_phone')->label('Teléfono'),
                TextEntry::make('contact_address')->label('Dirección')->placeholder('Sin dirección')->columnSpanFull(),
            ]),
            Section::make('Vehículo y período')->columns(2)->schema([
                TextEntry::make('vehicle.vehicleVersion.vehicleModel.brand.name')->label('Marca'),
                TextEntry::make('vehicle.vehicleVersion.vehicleModel.name')->label('Modelo'),
                TextEntry::make('vehicle.license_plate')->label('Patente'),
                TextEntry::make('start_date')->label('Fecha de retiro')->date('d/m/Y'),
                TextEntry::make('end_date')->label('Fecha de devolución')->date('d/m/Y'),
                TextEntry::make('start_time')->label('Hora de retiro pactada')->time('H:i')->placeholder('Desconocida'),
                TextEntry::make('end_time')->label('Hora de devolución pactada')->time('H:i')->placeholder('Desconocida'),
                TextEntry::make('estimated_amount')->label('Monto estimado')
                    ->state(fn (ReservationRequest $record): float => $record->estimatedAmount())->money('CLP'),
                TextEntry::make('status')->label('Estado')->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state),
                TextEntry::make('resolution_source')->label('Origen de resolución')->formatStateUsing(fn (?string $state) => match ($state) {
                    'manual' => 'Manual', 'automatic_timeout' => 'Automática (plazo)', default => 'Pendiente'
                }),
                TextEntry::make('created_at')->label('Fecha de solicitud')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone')),
                TextEntry::make('rejection_reason')->label('Motivo de rechazo')->placeholder('Sin rechazo'),
            ]),
        ]);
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
        return ['index' => ListReservationRequests::route('/'), 'history' => ReservationRequestHistory::route('/history'), 'view' => ViewReservationRequest::route('/{record}')];
    }
}
