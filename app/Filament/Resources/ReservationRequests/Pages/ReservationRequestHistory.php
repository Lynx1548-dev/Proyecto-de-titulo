<?php

namespace App\Filament\Resources\ReservationRequests\Pages;

use App\Filament\Resources\ReservationRequests\ReservationRequestResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReservationRequestHistory extends ListRecords
{
    protected static string $resource = ReservationRequestResource::class;

    protected static ?string $title = 'Historial de solicitudes';

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['approved', 'rejected']))
            ->emptyStateHeading('No hay solicitudes en el historial');
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('pending')->label('Volver a solicitudes pendientes')->url(ReservationRequestResource::getUrl('index'))];
    }
}
