<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Vehicle;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\Page;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class ListVehicles extends Page
{
    use WithPagination;

    protected static string $resource = VehicleResource::class;

    protected string $view = 'filament.resources.vehicles.pages.list-vehicles';

    #[Url]
    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function getTitle(): string
    {
        return 'Gestionar vehículos';
    }

    public function getBreadcrumb(): string
    {
        return 'Gestionar vehículos';
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Añadir vehículo'),
        ];
    }

    public function getVehicles(): LengthAwarePaginator
    {
        return Vehicle::query()
            ->withOperationalStatus()
            ->search($this->search)
            ->with([
                'vehicleVersion.vehicleModel.brand',
                'vehicleVersion.vehicleModel.vehicleCategory',
            ])
            ->orderBy('id', 'desc')
            ->paginate(9);
    }
}
