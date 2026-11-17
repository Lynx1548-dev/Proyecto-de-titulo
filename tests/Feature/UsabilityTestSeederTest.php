<?php

namespace Tests\Feature;

use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\MonthlyRentalReport;
use Database\Seeders\UsabilityTestSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class UsabilityTestSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_ranks_the_family_vehicle_first_in_the_previous_month(): void
    {
        User::factory()->create();

        $this->seed(UsabilityTestSeeder::class);

        $this->assertSame([5, 4], Vehicle::query()->with('vehicleVersion')->orderBy('id')->get()->pluck('vehicleVersion.passenger_capacity')->all());
        $report = app(MonthlyRentalReport::class)->forMonth(now(config('app.business_timezone'))->subMonthNoOverflow()->format('Y-m'));
        $this->assertSame([2, 1], array_column($report['vehicles'], 'count'));
        $this->assertStringContainsString('RKTP21', $report['vehicles'][0]['label']);
    }

    public function test_seeder_refuses_a_database_that_already_has_vehicles(): void
    {
        User::factory()->create();
        $this->seed(UsabilityTestSeeder::class);

        $this->assertThrows(fn () => $this->seed(UsabilityTestSeeder::class), LogicException::class);

        $this->assertDatabaseCount('rentals', 3);
    }

    public function test_seeder_refuses_testing_databases_other_than_the_isolated_one(): void
    {
        User::factory()->create();
        $isolatedDatabase = DB::connection()->getDatabaseName();
        DB::connection()->setDatabaseName('rentacar');

        try {
            $this->assertThrows(fn () => $this->seed(UsabilityTestSeeder::class), LogicException::class);
        } finally {
            DB::connection()->setDatabaseName($isolatedDatabase);
        }

        $this->assertDatabaseCount('vehicles', 0);
    }

    public function test_seeder_stores_actual_handover_times_in_utc(): void
    {
        User::factory()->create();

        $this->seed(UsabilityTestSeeder::class);

        $rental = Rental::query()->firstOrFail();
        $this->assertSame('10:00', $rental->delivered_at->timezone(config('app.business_timezone'))->format('H:i'));
        $this->assertSame('10:00', $rental->returned_at->timezone(config('app.business_timezone'))->format('H:i'));
        $this->assertSame('10:00', substr($rental->start_time, 0, 5));
    }

    public function test_seeder_refuses_local_databases_other_than_the_usability_one(): void
    {
        User::factory()->create();
        $this->app['env'] = 'local';

        $this->assertThrows(fn () => $this->seed(UsabilityTestSeeder::class), LogicException::class);

        $this->assertDatabaseCount('vehicles', 0);
    }
}
