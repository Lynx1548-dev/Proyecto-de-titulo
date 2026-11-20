<?php

namespace App\Filament\Resources\Rentals\Pages;

use App\Filament\Resources\Rentals\RentalResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RentalHistory extends ListRecords
{
    protected static string $resource = RentalResource::class;

    protected static ?string $title = 'Historial de arriendos';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['completed', 'cancelled']))
            ->emptyStateHeading('No hay arriendos finalizados ni cancelados');
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('current')->label('Volver a gestión de arriendos')->url(RentalResource::getUrl('index'))];
    }
}
