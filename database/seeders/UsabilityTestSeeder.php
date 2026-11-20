<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Loads the catalog and rental history used by the usability test sessions.
 *
 * Run once on the dedicated database, after creating the staff account:
 * php artisan db:seed --class=UsabilityTestSeeder
 */
class UsabilityTestSeeder extends Seeder
{
    public const DATABASE = 'rentacar_usabilidad';

    public function run(): void
    {
        $databaseName = DB::connection()->getDatabaseName();
        $isUsabilityDatabase = App::environment('local') && $databaseName === self::DATABASE;
        $isIsolatedTestDatabase = App::environment('testing') && preg_match('/\Arentacar_testing_[a-f0-9]{32}\z/', $databaseName) === 1;
        if (! $isUsabilityDatabase && ! $isIsolatedTestDatabase) {
            throw new LogicException('Usability data can only be seeded locally on the '.self::DATABASE.' database.');
        }
        if (Vehicle::query()->exists()) {
            throw new LogicException('The database already has vehicles. Restore a clean copy before seeding.');
        }
        $staff = User::query()->where('is_active', true)->oldest('id')->first()
            ?? throw new LogicException('Create the staff account with make:filament-user before seeding.');

        DB::transaction(function () use ($staff): void {
            $familyVehicle = $this->createVehicle('SUV', 'Toyota', 'Corolla Cross', 'XLI 2.0', 'Automática', 5, 3, 'RKTP21', 'Gris', 45000);
            $cityVehicle = $this->createVehicle('Citycar', 'Fiat', '500', 'Pop 1.4', 'Manual', 4, 1, 'SBHL64', 'Rojo', 25000);

            $customer = Customer::create([
                'rut' => Customer::normalizeRut('11.111.111-1'), 'first_name' => 'Camila', 'last_name' => 'Rojas',
                'email' => 'camila.rojas@example.com', 'phone' => '+56911111111', 'address' => 'Av. Ejemplo 123, Limache',
            ]);

            // Two rentals for the family vehicle and one for the city car make the report ranking unambiguous.
            $previousMonth = now(config('app.business_timezone'))->subMonthNoOverflow()->startOfMonth();
            foreach ([[$familyVehicle, 2], [$familyVehicle, 10], [$cityVehicle, 18]] as [$vehicle, $startDay]) {
                $startDate = $previousMonth->copy()->addDays($startDay);
                $endDate = $startDate->copy()->addDays(2);
                Rental::create([
                    'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'created_by_user_id' => $staff->id,
                    'start_date' => $startDate->toDateString(), 'end_date' => $endDate->toDateString(),
                    'start_time' => '10:00', 'end_time' => '10:00', 'agreed_daily_rate' => $vehicle->daily_rate,
                    'status' => 'completed', 'delivered_at' => $startDate->copy()->setTime(10, 0)->utc(), 'returned_at' => $endDate->copy()->setTime(10, 0)->utc(),
                ]);
            }
        });
    }

    private function createVehicle(string $category, string $brand, string $model, string $version, string $transmission,
        int $passengers, int $luggage, string $licensePlate, string $color, int $dailyRate): Vehicle
    {
        $vehicleModel = VehicleModel::create([
            'brand_id' => Brand::firstOrCreate(['name' => $brand])->id,
            'vehicle_category_id' => VehicleCategory::firstOrCreate(['name' => $category])->id,
            'name' => $model,
        ]);
        $vehicleVersion = VehicleVersion::create([
            'vehicle_model_id' => $vehicleModel->id, 'name' => $version, 'transmission' => $transmission,
            'fuel_type' => 'Gasolina', 'passenger_capacity' => $passengers, 'luggage_capacity' => $luggage,
        ]);

        return Vehicle::create([
            'vehicle_version_id' => $vehicleVersion->id, 'year' => 2023, 'license_plate' => $licensePlate,
            'color' => $color, 'odometer_km' => 30000, 'daily_rate' => $dailyRate, 'is_active' => true,
        ]);
    }
}
