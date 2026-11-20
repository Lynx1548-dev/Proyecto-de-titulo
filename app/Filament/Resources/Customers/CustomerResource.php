<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\ObservationsRelationManager;
use App\Models\Customer;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $navigationLabel = 'Gestionar clientes';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static bool $isGloballySearchable = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Datos del cliente')->columns(2)->columnSpanFull()->schema([
                TextInput::make('first_name')->label('Nombre')->required()->maxLength(150),
                TextInput::make('last_name')->label('Apellido')->required()->maxLength(150),
                TextInput::make('rut')->label('RUT')->required()->maxLength(20)->regex('/^[0-9.\- ]+[0-9kK]$/')
                    ->dehydrateStateUsing(fn (string $state) => Customer::normalizeRut($state))
                    ->rules([fn (?Customer $record) => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        // Historical records may carry a wrong check digit; only a changed RUT must be valid.
                        $isUnchanged = $record && Customer::normalizeRut($record->rut) === Customer::normalizeRut($value);
                        if (! $isUnchanged && ! Customer::hasValidRutCheckDigit($value)) {
                            $fail('El dígito verificador del RUT no es válido.');
                        }
                        if (Customer::withTrashed()->whereRaw("UPPER(REPLACE(REPLACE(REPLACE(rut, '.', ''), '-', ''), ' ', '')) = ?", [Customer::normalizeRut($value)])
                            ->when($record, fn ($query) => $query->whereKeyNot($record->id))->exists()) {
                            $fail('Este RUT ya pertenece a otro cliente.');
                        }
                    }]),
                TextInput::make('email')->label('Correo electrónico')->email()->required()->maxLength(255)
                    ->dehydrateStateUsing(fn (string $state) => mb_strtolower(trim($state))),
                TextInput::make('phone')->label('Teléfono')->tel()->maxLength(30),
                TextInput::make('address')->label('Dirección')->maxLength(255),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Datos del cliente')->columns(2)->columnSpanFull()->schema([
                TextEntry::make('first_name')->label('Nombre'),
                TextEntry::make('last_name')->label('Apellido'),
                TextEntry::make('rut')->label('RUT'),
                TextEntry::make('email')->label('Correo electrónico'),
                TextEntry::make('phone')->label('Teléfono')->placeholder('Sin teléfono'),
                TextEntry::make('address')->label('Dirección')->placeholder('Sin dirección'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('first_name')->label('Nombre')->sortable()->searchable(query: function (Builder $query, string $search): Builder {
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($search))).'%';
                $rut = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(Customer::normalizeRut($search))).'%';

                return $query->where(fn (Builder $query) => $query
                    ->whereRaw("LOWER(first_name || ' ' || last_name || ' ' || email || ' ' || COALESCE(phone, '')) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(REPLACE(REPLACE(REPLACE(rut, '.', ''), '-', ''), ' ', '')) LIKE ? ESCAPE '!'", [$rut]));
            }),
            TextColumn::make('last_name')->label('Apellido')->sortable(),
            TextColumn::make('rut')->label('RUT'),
            TextColumn::make('phone')->label('Teléfono')->placeholder('—'),
            TextColumn::make('email')->label('Correo electrónico')->wrap(),
            TextColumn::make('address')->label('Dirección')->limit(100)->wrap()->placeholder('Sin dirección'),
            TextColumn::make('observations_count')->counts('observations')->label('Observaciones')->badge(),
        ])->recordActions([
            ViewAction::make()->label('Ver observaciones'),
            EditAction::make()->label('Modificar datos'),
            static::deleteAction(),
        ])->defaultSort('first_name')->searchPlaceholder('Buscar por nombre, RUT, correo o teléfono')
            ->emptyStateHeading('No se encontraron clientes')->emptyStateDescription('Los clientes se registran al aceptar una solicitud de arriendo.');
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()->label('Eliminar cliente')->modalHeading('Eliminar cliente')
            ->modalDescription('El cliente saldrá del listado. Sus arriendos y observaciones se conservarán en el historial.')
            ->modalSubmitActionLabel('Eliminar cliente')->successNotificationTitle('Cliente eliminado');
    }

    public static function getRelations(): array
    {
        return [ObservationsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListCustomers::route('/'), 'view' => ViewCustomer::route('/{record}'), 'edit' => EditCustomer::route('/{record}/edit')];
    }
}
