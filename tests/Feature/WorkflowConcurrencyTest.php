<?php

namespace Tests\Feature;

use App\Http\Controllers\ProfileController;
use App\Mail\RentalCustomerCancellationMail;
use App\Mail\RentalStartedMail;
use App\Mail\ReservationRequestStatusMail;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\ReservationRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use App\Services\RentalWorkflow;
use App\Services\VehicleMaintenance;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;
use Throwable;

class WorkflowConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    /** @var array<int, resource> */
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 1)->setTime(12, 0));
        $this->assertTrue(function_exists('pcntl_fork') && function_exists('posix_kill'), 'Concurrency regression requires pcntl and posix.');
    }

    protected function afterRefreshingDatabase(): void
    {
        // Discard test activity before rolling back the migration that preserves historical actor IDs.
        $this->beforeApplicationDestroyed(fn () => DB::table('activity_logs')->truncate());
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as $pid => $stream) {
            if (pcntl_waitpid($pid, $status, WNOHANG) === 0) {
                posix_kill($pid, SIGKILL);
                pcntl_waitpid($pid, $status);
            }
            fclose($stream);
        }
        $this->workers = [];

        parent::tearDown();
    }

    public function test_concurrent_deletion_of_the_last_two_active_administrators_keeps_one(): void
    {
        $first = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $second = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $deleteProfile = function (int $userId): string {
            $user = User::query()->findOrFail($userId);
            $request = Request::create('/profile', 'DELETE', ['password' => 'password']);
            $request->setUserResolver(fn (): User => $user);
            $request->setLaravelSession(app('session')->driver());
            Auth::login($user);
            app(ProfileController::class)->destroy($request);

            return 'deleted';
        };

        $results = $this->contend(
            fn (): string => $deleteProfile($first->id),
            fn (): string => $deleteProfile($second->id),
            'users',
        );

        $this->assertSame([['outcome' => 'deleted', 'mails' => 0], ['outcome' => 'validation', 'mails' => 0]], $results);
        $this->assertSame(1, User::query()->where('role', 'admin')->where('is_active', true)->count());
    }

    public function test_admin_group_lock_allows_activity_foreign_key_check_from_another_connection(): void
    {
        $administrator = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $deleteProfile = function () use ($administrator): string {
            $user = User::query()->findOrFail($administrator->id);
            $request = Request::create('/profile', 'DELETE', ['password' => 'password']);
            $request->setUserResolver(fn (): User => $user);
            $request->setLaravelSession(app('session')->driver());
            Auth::login($user);
            app(ProfileController::class)->destroy($request);

            return 'deleted';
        };

        $deletion = $this->spawnWorker($deleteProfile, barrierQuery: 'for no key update');
        $this->assertSame('inserted', $this->receive($deletion['stream'])['event']);
        $recorder = $this->spawnWorker(function () use ($administrator): string {
            DB::table('activity_logs')->insert([
                'actor_id' => $administrator->id,
                'action' => 'test',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return 'recorded';
        });

        $this->assertSame(['outcome' => 'recorded', 'mails' => 0], $this->finishWorker($recorder));
        fwrite($deletion['stream'], "release\n");
        $this->assertSame(['outcome' => 'deleted', 'mails' => 0], $this->finishWorker($deletion));
    }

    public function test_concurrent_overlapping_approvals_create_only_one_rental(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicle();
        $first = $this->pendingRequest($vehicle);
        $second = $this->pendingRequest($vehicle);

        $results = $this->contend(
            fn (): string => app(RentalWorkflow::class)->approve($first, $user->id)->status,
            fn (): string => app(RentalWorkflow::class)->approve($second, $user->id)->status,
            'vehicles',
        );

        $this->assertSame([['outcome' => 'reserved', 'mails' => 1], ['outcome' => 'validation', 'mails' => 0]], $results);
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertDatabaseCount('rentals', 1);
    }

    public function test_concurrent_deliveries_of_the_same_vehicle_leave_only_one_active_rental(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicle();
        $customer = Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'race@example.test']);
        $first = Rental::create(['customer_id' => $customer->id, 'vehicle_id' => $vehicle->id, 'created_by_user_id' => $user->id,
            'start_date' => '2026-10-01', 'end_date' => '2026-10-03', 'start_time' => '13:00', 'end_time' => '14:00',
            'agreed_daily_rate' => 45000, 'status' => 'reserved']);
        $second = $first->replicate();
        $second->save();
        $deliver = function (Rental $rental): string {
            app(RentalWorkflow::class)->start($rental);

            return 'active';
        };

        $results = $this->contend(
            fn (): string => $deliver($first),
            fn (): string => $deliver($second),
            'vehicles',
        );

        $this->assertSame([['outcome' => 'active', 'mails' => 1], ['outcome' => 'validation', 'mails' => 0]], $results);
        $this->assertSame(1, Rental::query()->where('vehicle_id', $vehicle->id)->where('status', 'active')->count());
        $this->assertSame('active', $first->fresh()->status);
        $this->assertSame(now()->timestamp, $first->fresh()->delivered_at->timestamp);
        $this->assertDatabaseHas('rentals', ['id' => $second->id, 'status' => 'reserved', 'delivered_at' => null]);
    }

    public function test_customer_cancellation_and_delivery_are_serialized_at_the_pickup_day_boundary(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'race@example.test']);
        $vehicle = $this->vehicle();
        $makeRental = function () use ($customer, $user, $vehicle): Rental {
            return Rental::create([
                'customer_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'created_by_user_id' => $user->id,
                'start_date' => '2026-10-02',
                'end_date' => '2026-10-03',
                'start_time' => '09:00',
                'end_time' => '18:00',
                'agreed_daily_rate' => 45000,
                'status' => 'reserved',
            ]);
        };
        $cancellationWins = $makeRental();

        $results = $this->contend(
            function () use ($cancellationWins, $user): string {
                $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 1)->setTime(23, 59, 59));
                app(RentalWorkflow::class)->cancelBeforePickup($cancellationWins, $user->id, 'El cliente solicitó cancelar.');

                return 'cancelled';
            },
            function () use ($cancellationWins): string {
                $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 2)->setTime(0, 0, 1));
                app(RentalWorkflow::class)->start($cancellationWins);

                return 'active';
            },
            'rentals',
        );

        $this->assertSame([['outcome' => 'cancelled', 'mails' => 1], ['outcome' => 'validation', 'mails' => 0]], $results);
        $this->assertSame('cancelled', $cancellationWins->fresh()->status);

        $deliveryWins = $makeRental();
        $results = $this->contend(
            function () use ($deliveryWins): string {
                $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 2)->setTime(0, 0, 1));
                app(RentalWorkflow::class)->start($deliveryWins);

                return 'active';
            },
            function () use ($deliveryWins, $user): string {
                $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 1)->setTime(23, 59, 59));
                app(RentalWorkflow::class)->cancelBeforePickup($deliveryWins, $user->id, 'El cliente solicitó cancelar.');

                return 'cancelled';
            },
            'rentals',
        );

        $this->assertSame([['outcome' => 'active', 'mails' => 1], ['outcome' => 'validation', 'mails' => 0]], $results);
        $this->assertSame('active', $deliveryWins->fresh()->status);
        $this->assertNotNull($deliveryWins->fresh()->delivered_at);
    }

    public function test_concurrent_adjacent_approvals_preserve_the_exclusive_return_date(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicle();
        $first = $this->pendingRequest($vehicle);
        $second = $this->pendingRequest($vehicle, '2026-10-06', '2026-10-08');

        $results = $this->contend(
            fn (): string => app(RentalWorkflow::class)->approve($first, $user->id)->status,
            fn (): string => app(RentalWorkflow::class)->approve($second, $user->id)->status,
            'vehicles',
        );

        $this->assertSame([['outcome' => 'reserved', 'mails' => 1], ['outcome' => 'validation', 'mails' => 0]], $results);
        $this->assertDatabaseCount('rentals', 1);
        $this->assertSame('pending', $second->fresh()->status);
    }

    public function test_approval_winning_before_concurrent_scheduling_keeps_maintenance_pending(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicle();
        $request = $this->pendingRequest($vehicle);

        $results = $this->contend(
            fn (): string => app(RentalWorkflow::class)->approve($request, $user->id)->status,
            function () use ($vehicle, $user): string {
                app(VehicleMaintenance::class)->schedule($user->id, ['vehicle_id' => $vehicle->id, 'title' => 'Revisión concurrente', 'due_on' => '2026-10-01']);

                return 'scheduled';
            },
            'vehicles',
        );

        $this->assertSame([['outcome' => 'reserved', 'mails' => 1], ['outcome' => 'scheduled', 'mails' => 0]], $results);
        $this->assertDatabaseHas('maintenances', ['vehicle_id' => $vehicle->id, 'status' => 'scheduled', 'started_at' => null]);
        $this->assertDatabaseCount('rentals', 1);
    }

    public function test_due_scheduling_winning_the_vehicle_lock_prevents_concurrent_approval(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicle();
        $request = $this->pendingRequest($vehicle);

        $results = $this->contend(
            function () use ($vehicle, $user): string {
                app(VehicleMaintenance::class)->schedule($user->id, ['vehicle_id' => $vehicle->id, 'title' => 'Revisión concurrente', 'due_on' => '2026-10-01']);

                return 'scheduled';
            },
            fn (): string => app(RentalWorkflow::class)->approve($request, $user->id)->status,
            'vehicles',
        );

        $this->assertSame([['outcome' => 'scheduled', 'mails' => 0], ['outcome' => 'validation', 'mails' => 0]], $results);
        $this->assertDatabaseHas('maintenances', ['vehicle_id' => $vehicle->id, 'status' => 'in_progress']);
        $this->assertDatabaseCount('rentals', 0);
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_concurrent_due_scheduling_on_different_vehicles_does_not_deadlock(): void
    {
        $user = User::factory()->create();
        $firstVehicle = $this->vehicle();
        $secondVehicle = $firstVehicle->replicate();
        $secondVehicle->license_plate = 'RACE13';
        $secondVehicle->save();
        Maintenance::create(['vehicle_id' => $firstVehicle->id, 'user_id' => $user->id, 'title' => 'Pendiente A', 'due_on' => '2026-10-01', 'status' => 'scheduled']);
        Maintenance::create(['vehicle_id' => $secondVehicle->id, 'user_id' => $user->id, 'title' => 'Pendiente B', 'due_on' => '2026-10-01', 'status' => 'scheduled']);
        $scheduleFirst = function () use ($firstVehicle, $user): string {
            app(VehicleMaintenance::class)->schedule($user->id, ['vehicle_id' => $firstVehicle->id, 'title' => 'Nueva A', 'due_on' => '2026-10-01']);

            return 'scheduled';
        };
        $scheduleSecond = function () use ($secondVehicle, $user): string {
            app(VehicleMaintenance::class)->schedule($user->id, ['vehicle_id' => $secondVehicle->id, 'title' => 'Nueva B', 'due_on' => '2026-10-01']);

            return 'scheduled';
        };

        $firstWorker = $this->spawnWorker($scheduleFirst, barrierQuery: 'insert into "maintenances"');
        $this->assertSame('inserted', $this->receive($firstWorker['stream'])['event']);
        $secondWorker = $this->spawnWorker($scheduleSecond, barrierQuery: 'insert into "maintenances"');
        $this->assertSame('inserted', $this->receive($secondWorker['stream'])['event']);
        fwrite($firstWorker['stream'], "release\n");
        fwrite($secondWorker['stream'], "release\n");

        $results = [$this->finishWorker($firstWorker), $this->finishWorker($secondWorker)];

        $this->assertSame([['outcome' => 'scheduled', 'mails' => 0], ['outcome' => 'scheduled', 'mails' => 0]], $results);
        $this->assertDatabaseCount('maintenances', 4);
        $this->assertSame(2, Maintenance::query()->where('status', 'in_progress')->count());
        $this->assertSame(2, Maintenance::query()->where('status', 'scheduled')->count());
    }

    public function test_concurrent_due_activations_activate_a_scheduled_maintenance_only_once(): void
    {
        $vehicle = $this->vehicle();
        $maintenance = Maintenance::create(['vehicle_id' => $vehicle->id, 'user_id' => User::factory()->create()->id, 'title' => 'Revisión pendiente', 'due_on' => '2026-10-01', 'status' => 'scheduled']);

        $results = $this->contend(
            fn (): string => (string) app(VehicleMaintenance::class)->activateDue(),
            fn (): string => (string) app(VehicleMaintenance::class)->activateDue(),
            'vehicles',
        );

        $this->assertSame([['outcome' => '1', 'mails' => 0], ['outcome' => '0', 'mails' => 0]], $results);
        $this->assertSame('in_progress', $maintenance->fresh()->status);
        $this->assertDatabaseCount('maintenances', 1);
    }

    public function test_manual_start_and_due_activation_cannot_create_two_ongoing_maintenances(): void
    {
        $user = User::factory()->create();
        $vehicle = $this->vehicle();
        $scheduled = Maintenance::create(['vehicle_id' => $vehicle->id, 'user_id' => $user->id, 'title' => 'Programada', 'due_on' => '2026-10-01', 'status' => 'scheduled']);

        $results = $this->contend(
            function () use ($vehicle, $user): string {
                app(VehicleMaintenance::class)->start($vehicle, $user->id, ['title' => 'Ingreso manual']);

                return 'started';
            },
            fn (): string => (string) app(VehicleMaintenance::class)->activateDue(),
            'vehicles',
        );

        $this->assertSame([['outcome' => 'started', 'mails' => 0], ['outcome' => '0', 'mails' => 0]], $results);
        $this->assertSame('scheduled', $scheduled->fresh()->status);
        $this->assertSame(1, Maintenance::query()->where('status', 'in_progress')->count());
    }

    /** @return array{array{outcome: string, mails: int}, array{outcome: string, mails: int}} */
    private function contend(Closure $first, Closure $second, string $lockTable): array
    {
        $winner = $this->spawnWorker($first, $lockTable);
        $this->assertSame('locked', $this->receive($winner['stream'])['event']);
        $loser = $this->spawnWorker($second);
        $this->assertNotSame($winner['backend'], $loser['backend']);
        $deadline = microtime(true) + 5;
        $blocked = false;

        do {
            $blocked = (int) DB::selectOne('SELECT CASE WHEN ?::integer = ANY(pg_blocking_pids(?::integer)) THEN 1 ELSE 0 END AS blocked', [$winner['backend'], $loser['backend']])->blocked === 1;
            if (! $blocked) {
                usleep(1000);
            }
        } while (! $blocked && microtime(true) < $deadline);

        $this->assertTrue($blocked, 'The second PostgreSQL process never waited on the first process lock.');
        fwrite($winner['stream'], "release\n");

        return [$this->finishWorker($winner), $this->finishWorker($loser)];
    }

    /** @return array{pid: int, stream: resource, backend: int} */
    private function spawnWorker(Closure $operation, ?string $lockTable = null, ?string $barrierQuery = null): array
    {
        DB::disconnect();
        $sockets = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        if ($sockets === false) {
            throw new RuntimeException('Could not create concurrency barrier.');
        }
        $pid = pcntl_fork();
        if ($pid === -1) {
            throw new RuntimeException('Could not fork PostgreSQL worker.');
        }
        if ($pid === 0) {
            fclose($sockets[0]);
            $stream = $sockets[1];
            stream_set_timeout($stream, 10);
            try {
                DB::purge();
                DB::statement("SET statement_timeout = '10s'");
                $this->send($stream, ['event' => 'ready', 'backend' => DB::selectOne('SELECT pg_backend_pid() AS pid')->pid]);
                if ($lockTable !== null || $barrierQuery !== null) {
                    $held = false;
                    DB::listen(function (QueryExecuted $query) use ($stream, $lockTable, $barrierQuery, &$held): void {
                        $matchesLock = $lockTable !== null && str_contains($query->sql, 'from "'.$lockTable.'"') && str_contains($query->sql, 'for update');
                        $matchesBarrier = $barrierQuery !== null && str_contains($query->sql, $barrierQuery);
                        if (! $held && ($matchesLock || $matchesBarrier)) {
                            $held = true;
                            $this->send($stream, ['event' => $matchesBarrier ? 'inserted' : 'locked']);
                            if (trim((string) fgets($stream)) !== 'release') {
                                throw new RuntimeException('Concurrency barrier was not released.');
                            }
                        }
                    });
                }
                Mail::fake();
                try {
                    $outcome = $operation();
                } catch (ValidationException) {
                    $outcome = 'validation';
                }
                $mails = Mail::queued(ReservationRequestStatusMail::class)->count()
                    + Mail::queued(RentalStartedMail::class)->count()
                    + Mail::queued(RentalCustomerCancellationMail::class)->count();
                $this->send($stream, ['event' => 'finished', 'outcome' => $outcome, 'mails' => $mails]);
                DB::disconnect();
                fclose($stream);
                exit(0);
            } catch (Throwable $exception) {
                $this->send($stream, ['event' => 'error', 'message' => $exception::class.': '.$exception->getMessage()]);
                DB::disconnect();
                fclose($stream);
                exit(1);
            }
        }
        fclose($sockets[1]);
        stream_set_timeout($sockets[0], 15);
        $this->workers[$pid] = $sockets[0];
        $ready = $this->receive($sockets[0]);
        $this->assertSame('ready', $ready['event']);

        return ['pid' => $pid, 'stream' => $sockets[0], 'backend' => (int) $ready['backend']];
    }

    /**
     * @param  array{pid: int, stream: resource, backend: int}  $worker
     * @return array{outcome: string, mails: int}
     */
    private function finishWorker(array $worker): array
    {
        $result = $this->receive($worker['stream']);
        $this->assertSame('finished', $result['event'], $result['message'] ?? 'Worker did not finish.');
        pcntl_waitpid($worker['pid'], $status);
        fclose($worker['stream']);
        unset($this->workers[$worker['pid']]);
        $this->assertTrue(pcntl_wifexited($status));
        $this->assertSame(0, pcntl_wexitstatus($status));

        return ['outcome' => $result['outcome'], 'mails' => $result['mails']];
    }

    /**
     * @param  resource  $stream
     * @param  array<string, int|string>  $packet
     */
    private function send(mixed $stream, array $packet): void
    {
        fwrite($stream, json_encode($packet, JSON_THROW_ON_ERROR)."\n");
    }

    /**
     * @param  resource  $stream
     * @return array<string, int|string>
     */
    private function receive(mixed $stream): array
    {
        $line = fgets($stream);
        if ($line === false) {
            throw new RuntimeException('Worker closed or timed out at the concurrency barrier.');
        }

        return json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    }

    private function pendingRequest(Vehicle $vehicle, string $start = '2026-10-02', string $end = '2026-10-06'): ReservationRequest
    {
        $request = ReservationRequest::create(['vehicle_id' => $vehicle->id, 'contact_first_name' => 'Ana', 'contact_last_name' => 'Pérez', 'contact_rut' => '123456789', 'contact_email' => 'ana@example.test', 'contact_phone' => '+56 9 1234 5678', 'start_date' => $start, 'end_date' => $end, 'start_time' => '09:00', 'end_time' => '18:00', 'status' => 'pending']);
        $request->created_at = now()->subHours(25);
        $request->save();

        return $request;
    }

    private function vehicle(): Vehicle
    {
        $brand = Brand::firstOrCreate(['name' => 'Toyota']);
        $category = VehicleCategory::firstOrCreate(['name' => 'SUV']);
        $model = VehicleModel::firstOrCreate(['brand_id' => $brand->id, 'name' => 'RAV4'], ['vehicle_category_id' => $category->id]);
        $version = VehicleVersion::firstOrCreate(['vehicle_model_id' => $model->id, 'name' => 'Manual'], ['transmission' => 'Manual', 'fuel_type' => 'Gasolina', 'passenger_capacity' => 5]);

        return Vehicle::create(['vehicle_version_id' => $version->id, 'license_plate' => 'RACE12', 'year' => 2024, 'daily_rate' => 45000, 'is_active' => true]);
    }
}
