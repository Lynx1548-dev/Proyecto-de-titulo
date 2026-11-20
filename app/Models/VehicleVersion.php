<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleVersion extends Model
{
    protected $fillable = [
        'vehicle_model_id',
        'name',
        'transmission',
        'fuel_type',
        'passenger_capacity',
        'luggage_capacity',
    ];

    protected function casts(): array
    {
        return [
            'passenger_capacity' => 'integer',
            'luggage_capacity' => 'integer',
        ];
    }

    /**
     * @param  array{vehicle_model_id: int, transmission: string, fuel_type: string, passenger_capacity: int|string, luggage_capacity: int|string|null}  $specifications
     */
    public static function firstOrCreateForSpecifications(array $specifications): self
    {
        $specifications = [
            'vehicle_model_id' => $specifications['vehicle_model_id'],
            'transmission' => trim($specifications['transmission']),
            'fuel_type' => trim($specifications['fuel_type']),
            'passenger_capacity' => (int) $specifications['passenger_capacity'],
            'luggage_capacity' => filled($specifications['luggage_capacity']) ? (int) $specifications['luggage_capacity'] : null,
        ];
        $name = sprintf(
            '%s - %s - %d pasajeros - %s maletas',
            $specifications['transmission'],
            $specifications['fuel_type'],
            $specifications['passenger_capacity'],
            $specifications['luggage_capacity'] ?? 'sin especificar',
        );

        return self::query()->firstOrCreate($specifications, ['name' => $name]);
    }

    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}
