<?php

namespace App\Filament\Resources\Vehicles;

use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\RelationManagers\VehicleMaintenancesRelationManager;
use App\Filament\Resources\Vehicles\Schemas\VehicleForm;
use App\Models\Vehicle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class VehicleResource extends Resource
{
    protected static ?string $model = Vehicle::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Gestionar vehículos';

    protected static ?string $modelLabel = 'vehículo';

    protected static ?string $pluralModelLabel = 'vehículos';

    protected static ?string $recordTitleAttribute = 'license_plate';

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['license_plate', 'vehicleVersion.vehicleModel.name', 'vehicleVersion.vehicleModel.brand.name'];
    }

    protected static function applyGlobalSearchAttributeConstraints(Builder $query, string $search): void
    {
        $query->search($search);
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('vehicleVersion.vehicleModel.brand');
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return [
            'Marca' => $record->vehicleVersion?->vehicleModel?->brand?->name ?? '-',
            'Modelo' => $record->vehicleVersion?->vehicleModel?->name ?? '-',
        ];
    }

    /**
     * Turns a plate taken by a concurrent save into form errors and deletes only the photo stored by that attempt.
     *
     * @param  array<string, mixed>  $formData
     */
    public static function rejectConcurrentLicensePlate(UniqueConstraintViolationException $exception, array &$formData, ?string $attemptedImage, ?string $savedImage = null): never
    {
        if (! in_array($exception->index, ['vehicles_license_plate_unique', 'vehicles_license_plate_normalized_unique'], true)) {
            throw $exception;
        }

        $errors = ['data.license_plate' => 'Ya existe un vehículo con esta patente.'];

        if (filled($attemptedImage) && $attemptedImage !== $savedImage) {
            Storage::disk('public')->delete($attemptedImage);
            $formData['image'] = array_filter([$savedImage]);
            $errors['data.image'] = 'Vuelve a seleccionar la fotografía.';
        }

        throw ValidationException::withMessages($errors);
    }

    public static function form(Schema $schema): Schema
    {
        return VehicleForm::configure($schema);
    }

    public static function getRelations(): array
    {
        return [VehicleMaintenancesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVehicles::route('/'),
            'create' => CreateVehicle::route('/create'),
            'edit' => EditVehicle::route('/{record}/edit'),
        ];
    }
}
