<?php

namespace App\Filament\Resources\Maintenances\Pages;

use App\Filament\Resources\Maintenances\MaintenanceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MaintenanceHistory extends ListRecords
{
    protected static string $resource = MaintenanceResource::class;

    protected static ?string $title = 'Historial de mantenimientos';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['completed', 'cancelled']))
            ->defaultSort('updated_at', 'desc')->emptyStateHeading('No tienes mantenimientos realizados o cancelados')->emptyStateDescription(null);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('back')->label('Volver a mantenimiento')->url(MaintenanceResource::getUrl('index'))];
    }
}
