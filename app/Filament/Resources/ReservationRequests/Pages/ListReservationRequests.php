<?php

namespace App\Filament\Resources\ReservationRequests\Pages;

use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ListReservationRequests extends ListRecords
{
    protected static string $resource = ReservationRequestResource::class;

    protected static ?string $title = 'Solicitudes de arriendo';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending'))->filters([])
            ->emptyStateHeading('No tienes solicitudes pendientes, recarga la página si tienes dudas')
            ->emptyStateDescription(null);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('history')->label('Historial de solicitudes')->url(ReservationRequestResource::getUrl('history'))];
    }
}
