<?php

namespace App\Filament\Resources\Employees;

use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\User;
use App\Services\EmployeeManagement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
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

class EmployeeResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'employees';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Gestionar empleados';

    protected static ?string $modelLabel = 'empleado';

    protected static ?string $pluralModelLabel = 'empleados';

    protected static bool $isGloballySearchable = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('role', 'employee');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdministrator() ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canViewAny() && $record->role === 'employee';
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Datos del empleado')->columns(2)->columnSpanFull()->schema([
                TextInput::make('name')->label('Nombre')->required()->maxLength(150),
                TextInput::make('last_name')->label('Apellido')->required()->maxLength(150),
                TextInput::make('email')->label('Correo electrónico')->email()->required()->maxLength(255)->unique(ignoreRecord: true)
                    ->mutateStateForValidationUsing(fn (?string $state) => mb_strtolower(trim($state ?? '')))
                    ->dehydrateStateUsing(fn (string $state) => mb_strtolower(trim($state)))->columnSpanFull(),
            ]),
            Section::make('Acceso al panel')->columns(2)->columnSpanFull()->schema([
                TextInput::make('password')->label('Contraseña')->password()->revealable()->minLength(8)->maxLength(255)->confirmed()
                    ->required(fn (string $operation) => $operation === 'create')->dehydrated(fn (?string $state) => filled($state))
                    ->helperText('Al editar, déjala vacía para mantener la contraseña actual.'),
                TextInput::make('password_confirmation')->label('Confirmar contraseña')->password()->revealable()->dehydrated(false)
                    ->requiredWith('password'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nombre')->searchable(query: function (Builder $query, string $search): Builder {
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($search))).'%';

                return $query->whereRaw("LOWER(name || ' ' || COALESCE(last_name, '') || ' ' || email) LIKE ? ESCAPE '!'", [$pattern]);
            })->sortable(),
            TextColumn::make('last_name')->label('Apellido')->sortable(),
            TextColumn::make('email')->label('Correo electrónico')->wrap(),
            TextColumn::make('role')->label('Cargo')->formatStateUsing(fn () => 'Empleado'),
            TextColumn::make('is_active')->label('Estado')->badge()->formatStateUsing(fn (bool $state) => $state ? 'Activo' : 'Desvinculado')
                ->color(fn (bool $state) => $state ? 'success' : 'gray'),
            TextColumn::make('created_at')->label('Registrado el')->dateTime('d/m/Y')->timezone(config('app.business_timezone'))->sortable()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            SelectFilter::make('is_active')->label('Estado')->options(['1' => 'Activos', '0' => 'Desvinculados']),
        ])->recordActions([
            EditAction::make()->label('Modificar datos'),
            static::unlinkAction(),
        ])->searchPlaceholder('Buscar por nombre, apellido o correo')->defaultSort('name')->emptyStateHeading('No se encontraron empleados');
    }

    public static function unlinkAction(): Action
    {
        return Action::make('unlink')->label('Desvincular empleado')->color('danger')->requiresConfirmation()
            ->authorize(fn (User $record) => static::canEdit($record))
            ->visible(fn (User $record) => $record->is_active)
            ->modalHeading('Desvincular empleado')->modalDescription('El empleado perderá el acceso al panel. Sus registros se conservarán.')
            ->modalSubmitActionLabel('Desvincular empleado')
            ->action(function (User $record): void {
                app(EmployeeManagement::class)->unlink($record);
                Notification::make()->title('Empleado desvinculado')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListEmployees::route('/'), 'create' => CreateEmployee::route('/create'), 'edit' => EditEmployee::route('/{record}/edit')];
    }
}
