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

    public function vehicleModel(): BelongsTo
    {
        return $this->belongsTo(VehicleModel::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }
}