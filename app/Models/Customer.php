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

    /**
     * Checks the RUT check digit with the modulo 11 algorithm, where 10 is written as K and 11 as 0.
     */
    public static function hasValidRutCheckDigit(string $rut): bool
    {
        $rut = self::normalizeRut($rut);

        if (! preg_match('/^(\d+)([\dK])$/', $rut, $parts)) {
            return false;
        }

        $sum = 0;
        foreach (array_reverse(str_split($parts[1])) as $index => $digit) {
            $sum += (int) $digit * (2 + $index % 6);
        }

        $expected = 11 - $sum % 11;

        return $parts[2] === match ($expected) {
            10 => 'K',
            11 => '0',
            default => (string) $expected,
        };
    }
}
