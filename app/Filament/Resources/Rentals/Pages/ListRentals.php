<?php

namespace App\Filament\Resources\Rentals\Pages;

use App\Filament\Resources\Rentals\RentalResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListRentals extends ListRecords
{
    protected static string $resource = RentalResource::class;

    protected static ?string $title = 'Gestión de arriendos';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['reserved', 'active']))
            ->emptyStateHeading('No tienes arriendos pendientes o activos')->emptyStateDescription(null);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('history')->label('Historial de arriendos finalizados')->url(RentalResource::getUrl('history'))];
    }
}
