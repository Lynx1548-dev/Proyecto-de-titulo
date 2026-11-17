<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Brand;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $brand = Brand::findOrCreateByName($data['brand']);

        // Buscar o crear la categoría
        $category = VehicleCategory::firstOrCreate([
            'name' => trim($data['category']),
        ]);

        // Buscar o crear el modelo
        $vehicleModel = VehicleModel::firstOrCreate(
            [
                'brand_id' => $brand->id,
                'name' => trim($data['model']),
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

        $version = VehicleVersion::firstOrCreateForSpecifications([
            'vehicle_model_id' => $vehicleModel->id,
            'transmission' => $data['transmission'],
            'fuel_type' => $data['fuel_type'],
            'passenger_capacity' => $data['passenger_capacity'],
            'luggage_capacity' => $data['luggage_capacity'],
        ]);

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

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return parent::handleRecordCreation($data);
        } catch (UniqueConstraintViolationException $exception) {
            VehicleResource::rejectConcurrentLicensePlate($exception, $this->data, $data['image'] ?? null);
        }
    }
}
