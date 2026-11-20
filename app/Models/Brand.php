<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;

class Brand extends Model
{
    protected $fillable = [
        'name',
    ];

    /**
     * Reuses a brand that differs only in letter case, keeping its stored name.
     */
    public static function findOrCreateByName(string $name): self
    {
        $name = trim($name);
        $findExisting = fn (): ?self => self::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [$name])->first();

        try {
            return $findExisting() ?? self::query()->createOrFirst(['name' => $name]);
        } catch (UniqueConstraintViolationException $exception) {
            return $findExisting() ?? throw $exception;
        }
    }

    public function vehicleModels(): HasMany
    {
        return $this->hasMany(VehicleModel::class);
    }
}
