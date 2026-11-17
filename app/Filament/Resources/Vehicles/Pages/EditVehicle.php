<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Filament\Resources\Vehicles\VehicleMaintenanceActions;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Brand;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class EditVehicle extends EditRecord
{
    protected static string $resource = VehicleResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    public function getTitle(): string
    {
        return 'Editar vehículo';
    }

    public function getSubheading(): ?string
    {
        $vehicle = $this->getRecord();

        return trim(implode(' ', [
            $vehicle->vehicleVersion?->vehicleModel?->brand?->name,
            $vehicle->vehicleVersion?->vehicleModel?->name,
            '·',
            $vehicle->license_plate,
        ]));
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->getRecord()->loadMissing('vehicleVersion.vehicleModel.brand', 'vehicleVersion.vehicleModel.vehicleCategory');
        $version = $this->getRecord()->vehicleVersion;

        return array_merge($data, [
            'is_disabled' => ! $this->getRecord()->is_active,
            'brand' => $version?->vehicleModel?->brand?->name,
            'model' => $version?->vehicleModel?->name,
            'category' => $version?->vehicleModel?->vehicleCategory?->name,
            'transmission' => $version?->transmission,
            'fuel_type' => $version?->fuel_type,
            'passenger_capacity' => $version?->passenger_capacity,
            'luggage_capacity' => $version?->luggage_capacity,
        ]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['is_active'] = ! ($data['is_disabled'] ?? false);
        unset($data['is_disabled']);
        $brand = Brand::findOrCreateByName($data['brand']);
        $category = VehicleCategory::firstOrCreate(['name' => trim($data['category'])]);
        $model = VehicleModel::firstOrCreate([
            'brand_id' => $brand->id,
            'name' => trim($data['model']),
        ], [
            'vehicle_category_id' => $category->id,
        ]);

        if ($model->vehicle_category_id !== $category->id) {
            throw ValidationException::withMessages([
                'data.category' => 'Este modelo ya pertenece a otra categoría. Selecciona su categoría actual o indica otro modelo.',
            ]);
        }

        $version = VehicleVersion::firstOrCreateForSpecifications([
            'vehicle_model_id' => $model->id,
            'transmission' => $data['transmission'],
            'fuel_type' => $data['fuel_type'],
            'passenger_capacity' => $data['passenger_capacity'],
            'luggage_capacity' => $data['luggage_capacity'],
        ]);

        $data['vehicle_version_id'] = $version->id;
        unset($data['brand'], $data['model'], $data['category'], $data['transmission'], $data['fuel_type'], $data['passenger_capacity'], $data['luggage_capacity']);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
        } catch (UniqueConstraintViolationException $exception) {
            // The aborted PostgreSQL transaction rejects queries, so restore the loaded values without refresh().
            $record->setRawAttributes($record->getRawOriginal());

            VehicleResource::rejectConcurrentLicensePlate($exception, $this->data, $data['image'] ?? null, $record->image);
        }
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Guardar cambios');
    }

    protected function getCancelFormAction(): Action
    {
        return parent::getCancelFormAction()->label('Cancelar');
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Vehículo actualizado';
    }

    protected function getRedirectUrl(): string
    {
        return VehicleResource::getUrl('index');
    }

    protected function getHeaderActions(): array
    {
        return [
            ...VehicleMaintenanceActions::make(),
        ];
    }
}
