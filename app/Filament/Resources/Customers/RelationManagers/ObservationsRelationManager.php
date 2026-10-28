<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\CreateAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ObservationsRelationManager extends RelationManager
{
    protected static string $relationship = 'observations';

    protected static ?string $title = 'Observaciones';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Título')->required()->maxLength(150),
            Textarea::make('description')->label('Descripción')->required()->maxLength(10000)->rows(6),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label('Título')->searchable()->wrap()->placeholder('Sin título'),
            TextColumn::make('description')->label('Descripción')->limit(100)->wrap(),
            TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone'))->sortable(),
            TextColumn::make('user.name')->label('Registrada por'),
        ])->headerActions([
            CreateAction::make()->label('Agregar observación')->modalHeading('Nueva observación')->modalSubmitActionLabel('Guardar observación')
                ->authorize(fn () => CustomerResource::canEdit($this->getOwnerRecord()))
                ->mutateDataUsing(function (array $data): array {
                    abort_unless(CustomerResource::canEdit($this->getOwnerRecord()), 403);
                    $data['user_id'] = auth()->id();

                    return $data;
                })->successNotificationTitle('Observación guardada'),
        ])->recordActions([
            ViewAction::make()->label('Ver detalle')->slideOver()->modalHeading('Detalle de observación')->schema([
                TextEntry::make('title')->label('Título')->placeholder('Sin título'),
                TextEntry::make('description')->label('Descripción')->columnSpanFull(),
                TextEntry::make('created_at')->label('Fecha')->dateTime('d/m/Y H:i')->timezone(config('app.business_timezone')),
                TextEntry::make('user.name')->label('Registrada por'),
            ]),
        ])->defaultSort('created_at', 'desc')->emptyStateHeading('Este cliente no tiene observaciones')->emptyStateDescription(null);
    }
}
