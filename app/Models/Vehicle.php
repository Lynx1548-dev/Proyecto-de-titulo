<?php

namespace App\Models;

use App\Models\Concerns\ResolvesPositiveIntegerRouteKeys;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Vehicle extends Model
{
    use ResolvesPositiveIntegerRouteKeys;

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

    public static function normalizeLicensePlate(?string $licensePlate): string
    {
        return mb_strtoupper(str_replace([' ', '-', '.', '_'], '', trim((string) $licensePlate)));
    }

    protected function licensePlate(): Attribute
    {
        return Attribute::make(set: fn (?string $value): string => self::normalizeLicensePlate($value));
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

    public function scopeAvailableBetween(Builder $query, string $startDate, string $endDate, ?string $startTime = null): Builder
    {
        return $query->where('is_active', true)
            ->whereDoesntHave('rentals', function (Builder $rentals) use ($startDate, $endDate, $startTime): void {
                $rentals->where(function (Builder $conflicts) use ($startDate, $endDate, $startTime): void {
                    $conflicts->where(function (Builder $active) use ($startDate, $endDate): void {
                        $active->whereIn('status', ['reserved', 'active'])
                            ->where(fn (Builder $period) => $period->overdue()->orWhere(fn (Builder $period) => $period->overlappingPeriod($startDate, $endDate)));
                    })->orWhere(function (Builder $completed) use ($startDate, $endDate, $startTime): void {
                        $dayStart = Carbon::parse($startDate, 'America/Santiago')->startOfDay()->utc();
                        $cleanupStart = Carbon::parse($startDate.' '.($startTime ?? '00:00'), 'America/Santiago')->subHours(2)->utc();
                        $afterEnd = Carbon::parse($endDate, 'America/Santiago')->addDay()->startOfDay()->utc();
                        $completed->where('status', 'completed')->where(function (Builder $period) use ($dayStart, $cleanupStart, $afterEnd): void {
                            $period->where(fn (Builder $returned) => $returned->where('returned_at', '>=', $dayStart)->where('returned_at', '<', $afterEnd))
                                ->orWhere(fn (Builder $returned) => $returned->where('returned_at', '>', $cleanupStart)->where('returned_at', '<', $dayStart));
                        });
                    });
                });
            })
            ->whereDoesntHave('maintenances', function (Builder $maintenances) use ($endDate): void {
                $maintenances->where('status', 'in_progress')
                    ->orWhere(function (Builder $maintenances) use ($endDate): void {
                        $maintenances->where('status', 'scheduled')
                            ->whereDate('due_on', '<=', $endDate);
                    });
            });
    }

    public function scopeWithOperationalStatus(Builder $query): Builder
    {
        $today = now(config('app.business_timezone'))->toDateString();

        return $query->withExists([
            'rentals as currently_rented' => fn ($query) => $query->where('status', 'active'),
            'maintenances as currently_maintained' => fn ($query) => $query->where('status', 'in_progress'),
            'maintenances as maintenance_pending' => fn ($query) => $query->where('status', 'scheduled')->whereDate('due_on', '<=', $today),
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

        return $this->currently_maintained ? 'En mantención' : ($this->currently_rented ? 'Arrendado' : ($this->maintenance_pending ? 'Mantención pendiente' : 'Disponible'));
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
