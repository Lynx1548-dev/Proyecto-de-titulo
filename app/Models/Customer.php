<?php

namespace App\Models;

use App\Models\Concerns\ResolvesPositiveIntegerRouteKeys;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use ResolvesPositiveIntegerRouteKeys, SoftDeletes;

    protected $fillable = ['rut', 'first_name', 'last_name', 'email', 'phone', 'address'];

    public function observations(): HasMany
    {
        return $this->hasMany(CustomerObservation::class);
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public static function normalizeRut(string $rut): string
    {
        return strtoupper(str_replace(['.', '-', ' '], '', trim($rut)));
    }
}
