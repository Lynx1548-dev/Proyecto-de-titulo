<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Brand;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Validation\ValidationException;

class CreateVehicle extends CreateRecord
{
    protected static string $resource = VehicleResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    public function getTitle(): string
    {
        return 'Añadir vehículo';
    }

    public function getSubheading(): ?string
    {
        return 'Completa los datos, la fotografía y la tarifa del nuevo vehículo.';
    }

    public function getBreadcrumb(): string
    {
        return 'Añadir vehículo';
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Guardar vehículo');
    }

    protected function getCreateAnotherFormAction(): Action
    {
        return parent::getCreateAnotherFormAction()->label('Guardar y añadir otro');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Cancelar');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Vehículo añadido correctamente';
    }

    protected function getRedirectUrl(): string
    {
        return VehicleResource::getUrl('index');
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['is_active'] = ! ($data['is_disabled'] ?? false);
        unset($data['is_disabled']);
        // Buscar o crear la marca
        $brand = Brand::firstOrCreate([
            'name' => $data['brand'],
        ]);

        // Buscar o crear la categoría
        $category = VehicleCategory::firstOrCreate([
            'name' => $data['category'],
        ]);

        // Buscar o crear el modelo
        $vehicleModel = VehicleModel::firstOrCreate(
            [
                'brand_id' => $brand->id,
                'name' => $data['model'],
            ],
            [
                'vehicle_category_id' => $category->id,
            ]
        );

        if ($vehicleModel->vehicle_category_id !== $category->id) {
            throw ValidationException::withMessages([
                'data.category' => 'Este modelo ya pertenece a otra categoría. Selecciona su categoría actual o indica otro modelo.',
            ]);
        }

        // Crear un nombre para la versión
        $versionName = sprintf(
            '%s - %s - %s pasajeros - %s maletas',
            $data['transmission'],
            $data['fuel_type'],
            $data['passenger_capacity'],
            $data['luggage_capacity']
        );

        // Buscar o crear la versión
        $version = VehicleVersion::firstOrCreate(
            [
                'vehicle_model_id' => $vehicleModel->id,
                'name' => $versionName,
            ],
            [
                'transmission' => $data['transmission'],
                'fuel_type' => $data['fuel_type'],
                'passenger_capacity' => $data['passenger_capacity'],
                'luggage_capacity' => $data['luggage_capacity'],
            ]
        );

        // Conectar el vehículo con la versión
        $data['vehicle_version_id'] = $version->id;

        // Estos campos pertenecen a otras tablas,
        // por lo que no deben intentar guardarse en vehicles.
        unset(
            $data['brand'],
            $data['model'],
            $data['category'],
            $data['transmission'],
            $data['fuel_type'],
            $data['passenger_capacity'],
            $data['luggage_capacity']
        );

        return $data;
    }
}
