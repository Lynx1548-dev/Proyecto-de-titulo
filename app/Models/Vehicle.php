<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Vehicle extends Model
{
    protected $fillable = [
        'vehicle_version_id',
        'year',
        'license_plate',
        'color',
        'odometer_km',
        'daily_rate',
        'is_active',
        'image',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'odometer_km' => 'integer',
            'daily_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function vehicleVersion(): BelongsTo
    {
        return $this->belongsTo(VehicleVersion::class);
    }

    public function scopeSearch(Builder $query, string $search): Builder
    {
        $term = mb_strtolower(str_replace([' ', '-', '.', '_'], '', trim($search)));

        if ($term === '') {
            return $query;
        }

        $pattern = '%'.str_replace(['!', '%'], ['!!', '!%'], $term).'%';
        $normalized = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(%s, ' ', ''), '-', ''), '.', ''), '_', '')) LIKE ? ESCAPE '!'";

        return $query->where(function (Builder $query) use ($normalized, $pattern): void {
            $query->whereRaw(sprintf($normalized, $query->qualifyColumn('license_plate')), [$pattern])
                ->orWhereHas('vehicleVersion.vehicleModel', function (Builder $query) use ($normalized, $pattern): void {
                    $query->whereRaw(sprintf($normalized, $query->qualifyColumn('name')), [$pattern]);
                })
                ->orWhereHas('vehicleVersion.vehicleModel.brand', function (Builder $query) use ($normalized, $pattern): void {
                    $query->whereRaw(sprintf($normalized, $query->qualifyColumn('name')), [$pattern]);
                });
        });
    }

    public function scopeAvailableBetween(Builder $query, string $startDate, string $endDate): Builder
    {
        return $query->where('is_active', true)
            ->whereNotExists(function ($query) use ($startDate, $endDate) {
                $query->select(DB::raw(1))->from('rentals')->whereColumn('rentals.vehicle_id', 'vehicles.id')
                    ->whereIn('status', ['reserved', 'active'])
                    ->where('start_date', '<=', $endDate)->where('end_date', '>=', $startDate);
            });
    }

    public function scopeWithOperationalStatus(Builder $query): Builder
    {
        $today = now('America/Santiago');

        return $query->withExists([
            'rentals as currently_rented' => fn ($query) => $query->where('status', 'active'),
            'maintenances as currently_maintained' => fn ($query) => $query->where('status', 'in_progress')
                ->orWhere(fn ($query) => $query->where('status', 'scheduled')->whereDate('due_on', '<=', $today->toDateString()))
                ->orWhere(fn ($query) => $query->where('status', 'scheduled')
                    ->where('blocked_from', '<=', $today->copy()->endOfDay())->where('blocked_until', '>=', $today->copy()->startOfDay())),
        ]);
    }

    public function operationalStatus(): string
    {
        if (! $this->is_active) {
            return 'Desactivado';
        }
        if (! array_key_exists('currently_rented', $this->getAttributes())) {
            $status = self::query()->whereKey($this->id)->withOperationalStatus()->first();

            return $status?->operationalStatus() ?? 'Disponible';
        }

        return $this->currently_maintained ? 'En mantención' : ($this->currently_rented ? 'Arrendado' : 'Disponible');
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(Maintenance::class);
    }

    public function reservationRequests(): HasMany
    {
        return $this->hasMany(ReservationRequest::class);
    }
}
