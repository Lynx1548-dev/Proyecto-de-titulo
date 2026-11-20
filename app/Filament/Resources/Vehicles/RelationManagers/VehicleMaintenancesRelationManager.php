<?php

namespace App\Filament\Resources\Vehicles\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VehicleMaintenancesRelationManager extends RelationManager
{
    protected static string $relationship = 'maintenances';

    protected static ?string $title = 'Historial técnico';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('due_on')->label('Fecha')->date('d/m/Y')->sortable(),
            TextColumn::make('title')->label('Título')->wrap(),
            TextColumn::make('description')->label('Descripción')->wrap()->placeholder('—'),
        ])->defaultSort('due_on', 'desc')->emptyStateHeading('Este vehículo no tiene mantenciones registradas')->emptyStateDescription(null);
    }
}
