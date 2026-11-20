<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\RelationManagers\VehicleMaintenancesRelationManager;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Maintenance;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use Exception;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EditVehicleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
    }

    public function test_edit_page_returns_404_for_malformed_vehicle_ids(): void
    {
        $this->withoutVite();
        $vehicle = $this->createVehicle();

        foreach (['abc', '9223372036854775808'] as $malformedId) {
            $this->get('/admin/vehicles/'.$malformedId.'/edit')->assertNotFound();
        }
        $this->get('/admin/vehicles/'.$vehicle->id.'/edit')->assertOk();
    }

    public static function supportedRasterPhotos(): array
    {
        return [
            'JPEG' => ['photo.jpg'],
            'PNG' => ['photo.png'],
            'WebP' => ['photo.webp'],
        ];
    }

    #[DataProvider('supportedRasterPhotos')]
    public function test_create_stores_supported_raster_photo_with_generated_name(string $filename): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->image($filename);

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($photo))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(VehicleResource::getUrl('index'));

        $storedPath = Vehicle::query()->where('license_plate', 'ZXCV12')->firstOrFail()->image;

        $this->assertStringStartsWith('vehicles/', $storedPath);
        $this->assertNotSame($filename, basename($storedPath));
        $this->assertSame(pathinfo($filename, PATHINFO_EXTENSION), pathinfo($storedPath, PATHINFO_EXTENSION));
        $this->assertTrue(Storage::disk('public')->exists($storedPath));
    }

    public function test_create_rejects_a_category_that_conflicts_with_an_existing_model(): void
    {
        Storage::fake('public');
        $existingVehicle = $this->createVehicle();
        $existingModel = $existingVehicle->vehicleVersion->vehicleModel;
        $existingCategoryId = $existingModel->vehicle_category_id;
        $photo = UploadedFile::fake()->image('new-vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm(array_merge($this->vehicleCreateForm($photo), [
                'brand' => 'Mercedes-Benz',
                'model' => 'A200',
                'category' => 'SUV',
            ]))
            ->call('create')
            ->assertHasFormErrors(['category']);

        $this->assertSame(1, Vehicle::query()->count());
        $this->assertSame(1, VehicleVersion::query()->count());
        $this->assertSame($existingCategoryId, $existingModel->fresh()->vehicle_category_id);
        $this->assertDatabaseMissing('vehicle_categories', ['name' => 'SUV']);
        $this->assertSame(1, ActivityLog::query()->where('subject_type', 'VehicleCategory')->count());
    }

    public function test_vehicle_creation_reuses_version_created_by_edit_with_unspecified_luggage_capacity(): void
    {
        Storage::fake('public');
        $firstImage = UploadedFile::fake()->image('first-vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($firstImage))
            ->call('create')
            ->assertHasNoFormErrors();

        $firstVehicle = Vehicle::query()->where('license_plate', 'ZXCV12')->firstOrFail();
        Livewire::test(EditVehicle::class, ['record' => $firstVehicle->id])
            ->fillForm(['luggage_capacity' => null])
            ->call('save')
            ->assertHasNoFormErrors();

        $version = $firstVehicle->fresh()->vehicleVersion;
        $secondImage = UploadedFile::fake()->image('second-vehicle.jpg');
        Livewire::test(CreateVehicle::class)
            ->fillForm(array_replace($this->vehicleCreateForm($secondImage), [
                'license_plate' => 'ZXCV13',
                'luggage_capacity' => null,
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        $secondVehicle = Vehicle::query()->where('license_plate', 'ZXCV13')->firstOrFail();

        $this->assertSame('Manual - Gasolina - 5 pasajeros - sin especificar maletas', $version->name);
        $this->assertSame($version->id, $secondVehicle->vehicle_version_id);
        $this->assertSame(2, VehicleVersion::query()->count());
    }

    public function test_vehicle_created_in_filament_opens_and_saves_unchanged(): void
    {
        $this->freezeTime();
        Storage::fake('public');
        $photo = UploadedFile::fake()->image('elantra.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($photo))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect(VehicleResource::getUrl('index'));

        $vehicle = Vehicle::query()->where('license_plate', 'ZXCV12')->firstOrFail();
        $this->assertDatabaseHas('activity_logs', [
            'subject_type' => 'Vehicle', 'subject_id' => $vehicle->id, 'action' => 'created',
            'actor_id' => auth()->id(), 'created_at' => now()->toDateTimeString(),
        ]);
        foreach (['Brand', 'VehicleCategory', 'VehicleModel', 'VehicleVersion'] as $subjectType) {
            $this->assertDatabaseHas('activity_logs', ['subject_type' => $subjectType, 'action' => 'created', 'actor_id' => auth()->id()]);
        }
        $imagePath = $vehicle->image;
        $versionId = $vehicle->vehicle_version_id;
        $editUrl = VehicleResource::getUrl('edit', ['record' => $vehicle->id]);

        $this->get($editUrl)->assertOk();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->assertSuccessful()
            ->assertFormSet([
                'brand' => 'Hyundai',
                'model' => 'Elantra',
                'category' => 'Sedán',
                'year' => 2024,
                'license_plate' => 'ZXCV12',
                'transmission' => 'Manual',
                'fuel_type' => 'Gasolina',
                'passenger_capacity' => 5,
                'luggage_capacity' => 3,
                'daily_rate' => '50000',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(VehicleResource::getUrl('index'));

        $vehicle = $vehicle->fresh();
        $this->assertModelExists($vehicle);
        $this->assertSame('ZXCV12', $vehicle->license_plate);
        $this->assertSame(2024, $vehicle->year);
        $this->assertSame('50000.00', $vehicle->daily_rate);
        $this->assertSame($versionId, $vehicle->vehicle_version_id);
        $this->assertSame('Hyundai', $vehicle->vehicleVersion->vehicleModel->brand->name);
        $this->assertSame('Elantra', $vehicle->vehicleVersion->vehicleModel->name);
        $this->assertSame('Sedán', $vehicle->vehicleVersion->vehicleModel->vehicleCategory->name);
        $this->assertSame($imagePath, $vehicle->image);
        $this->assertTrue(Storage::disk('public')->exists($imagePath));
    }

    public static function unsupportedPhotoContents(): array
    {
        return [
            'SVG' => ['photo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
            'HTML disguised as PNG' => ['photo.png', '<!doctype html><script>alert(1)</script>'],
        ];
    }

    #[DataProvider('unsupportedPhotoContents')]
    public function test_svg_and_non_image_content_are_rejected(string $filename, string $content): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->createWithContent($filename, $content);
        $photo->mimeType(mime_content_type($photo->getPathname()));

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($photo))
            ->call('create')
            ->assertHasFormErrors(['image']);

        $this->assertSame(0, Vehicle::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles('vehicles'));
    }

    public static function unsafePhotoExtensions(): array
    {
        return [
            'HTML' => ['photo.html'],
            'PHP' => ['photo.php'],
        ];
    }

    #[DataProvider('unsafePhotoExtensions')]
    public function test_photo_with_unapproved_extension_is_rejected(string $filename): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->image($filename);

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($photo))
            ->call('create')
            ->assertHasFormErrors(['image']);

        $this->assertSame(0, Vehicle::query()->count());
    }

    public function test_photo_over_five_megabytes_is_rejected(): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->image('large.jpg')->size(5121);

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($photo))
            ->call('create')
            ->assertHasFormErrors(['image']);

        $this->assertSame(0, Vehicle::query()->count());
    }

    public function test_existing_svg_path_can_be_preserved_when_editing_other_fields(): void
    {
        Storage::fake('public');
        $vehicle = $this->createVehicle();
        $existingPath = 'vehicles/legacy.svg';
        Storage::disk('public')->put($existingPath, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $vehicle->update(['image' => $existingPath]);

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['daily_rate' => 45000])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($existingPath, $vehicle->fresh()->image);
        $this->assertTrue(Storage::disk('public')->exists($existingPath));
    }

    public function test_edit_rejects_referencing_another_vehicle_image(): void
    {
        Storage::fake('public');
        $vehicle = $this->createVehicle();
        $originalPath = 'vehicles/current.png';
        $otherPath = 'vehicles/other.png';
        Storage::disk('public')->put($originalPath, UploadedFile::fake()->image('current.png')->get());
        Storage::disk('public')->put($otherPath, UploadedFile::fake()->image('other.png')->get());
        $vehicle->update(['image' => $originalPath]);

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['image' => [$otherPath]])
            ->call('save')
            ->assertHasFormErrors(['image']);

        $this->assertSame($originalPath, $vehicle->fresh()->image);
    }

    public function test_edit_form_loads_related_vehicle_data(): void
    {
        $vehicle = $this->createVehicle();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->assertSuccessful()
            ->assertSee('Identificación del vehículo')
            ->assertSee('Tarifa y disponibilidad')
            ->assertFormSet([
                'brand' => 'Mercedes-Benz',
                'model' => 'A200',
                'category' => 'Hatchback',
                'license_plate' => 'ABCD12',
                'transmission' => 'Automática',
                'fuel_type' => 'Gasolina',
                'passenger_capacity' => 4,
                'luggage_capacity' => 4,
            ]);
    }

    public function test_vehicle_maintenance_history_shows_all_records_newest_first_and_only_for_that_vehicle(): void
    {
        $vehicle = $this->createVehicle();
        $otherVehicle = $vehicle->replicate();
        $otherVehicle->license_plate = 'WXYZ34';
        $otherVehicle->save();

        $this->createMaintenance($vehicle, 'Mantención futura', 'Detalle futuro', '2026-10-05', 'scheduled');
        $this->createMaintenance($vehicle, 'Mantención cancelada', 'Detalle cancelado', '2026-10-03', 'cancelled');
        $this->createMaintenance($vehicle, 'Mantención en curso', 'Detalle en curso', '2026-10-04', 'in_progress');
        $this->createMaintenance($vehicle, 'Mantención realizada', 'Detalle realizado', '2026-10-02', 'completed');
        $otherMaintenance = $this->createMaintenance($otherVehicle, 'Otro vehículo', 'No debe aparecer', '2026-10-06', 'scheduled');
        $orderedMaintenances = Maintenance::query()->where('vehicle_id', $vehicle->id)->orderByDesc('due_on')->get();

        Livewire::test(VehicleMaintenancesRelationManager::class, ['ownerRecord' => $vehicle, 'pageClass' => EditVehicle::class])
            ->assertCanSeeTableRecords($orderedMaintenances, inOrder: true)
            ->assertCanNotSeeTableRecords([$otherMaintenance])
            ->assertSee('Detalle futuro')
            ->assertSee('Detalle cancelado')
            ->assertSee('Detalle en curso')
            ->assertSee('Detalle realizado');
    }

    public function test_vehicle_maintenance_history_shows_an_empty_state_without_maintenance_records(): void
    {
        Livewire::test(VehicleMaintenancesRelationManager::class, [
            'ownerRecord' => $this->createVehicle(),
            'pageClass' => EditVehicle::class,
        ])->assertSee('Este vehículo no tiene mantenciones registradas');
    }

    public function test_price_and_status_can_be_saved_without_replacing_the_version(): void
    {
        $this->freezeTime();
        $vehicle = $this->createVehicle();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['daily_rate' => 45000, 'is_disabled' => true])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(VehicleResource::getUrl('index'));

        $this->assertSame('45000.00', $vehicle->fresh()->daily_rate);
        $this->assertFalse($vehicle->fresh()->is_active);
        $this->assertSame($vehicle->vehicle_version_id, $vehicle->fresh()->vehicle_version_id);
        $this->assertSame(1, VehicleVersion::count());
        $entry = ActivityLog::query()->where('subject_type', 'Vehicle')->where('subject_id', $vehicle->id)->where('action', 'updated')->sole();
        $this->assertSame(auth()->id(), $entry->actor_id);
        $this->assertSame(now()->timestamp, $entry->created_at->timestamp);
        $this->assertSame(['daily_rate', 'is_active'], $entry->changed_fields);
    }

    public function test_vehicle_can_be_disabled_with_existing_rentals_without_changing_them_or_accepting_requests(): void
    {
        $vehicle = $this->createVehicle();
        $customer = Customer::create(['rut' => '123456789', 'first_name' => 'Ana', 'last_name' => 'Pérez', 'email' => 'ana@example.com']);
        $userId = User::factory()->create()->id;
        $activeRental = Rental::create([
            'vehicle_id' => $vehicle->id, 'customer_id' => $customer->id,
            'created_by_user_id' => $userId, 'start_date' => '2026-10-01', 'end_date' => '2026-10-04',
            'agreed_daily_rate' => 45000, 'status' => 'active', 'delivered_at' => now(),
        ]);
        $reservedRental = Rental::create([
            'vehicle_id' => $vehicle->id, 'customer_id' => $customer->id,
            'created_by_user_id' => $userId, 'start_date' => '2026-10-04', 'end_date' => '2026-10-06',
            'agreed_daily_rate' => 45000, 'status' => 'reserved',
        ]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['is_disabled' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($vehicle->fresh()->is_active);
        $this->assertSame('active', $activeRental->fresh()->status);
        $this->assertSame($customer->id, $activeRental->fresh()->customer_id);
        $this->assertSame('2026-10-01', $activeRental->fresh()->start_date->toDateString());
        $this->assertSame('2026-10-04', $activeRental->fresh()->end_date->toDateString());
        $this->assertSame('45000.00', $activeRental->fresh()->agreed_daily_rate);
        $this->assertNotNull($activeRental->fresh()->delivered_at);
        $this->assertSame('reserved', $reservedRental->fresh()->status);
        $this->assertSame($customer->id, $reservedRental->fresh()->customer_id);
        $this->assertSame('2026-10-04', $reservedRental->fresh()->start_date->toDateString());
        $this->assertSame('2026-10-06', $reservedRental->fresh()->end_date->toDateString());
        $this->assertSame('45000.00', $reservedRental->fresh()->agreed_daily_rate);

        $this->travelTo(now(config('app.business_timezone'))->setDate(2026, 10, 5)->setTime(12, 0));
        $startDate = now(config('app.business_timezone'))->addDays(2)->toDateString();
        $endDate = now(config('app.business_timezone'))->addDays(4)->toDateString();
        $url = URL::temporarySignedRoute('rental.request', now()->addHours(2), [
            'vehicle' => $vehicle->id, 'start_date' => $startDate, 'end_date' => $endDate, 'start_time' => '09:00', 'end_time' => Carbon::parse($endDate)->isSaturday() ? '14:00' : '18:00',
        ]);
        $this->post($url, [
            'nombre' => 'Ana', 'apellido' => 'Pérez', 'rut' => '12.345.678-5',
            'correo' => 'ana@example.com', 'telefono' => '+56 9 1234 5678',
        ])->assertRedirect()->assertSessionHas('notice')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reservation_requests', 0);
    }

    public function test_specification_changes_do_not_modify_another_vehicle_sharing_the_version(): void
    {
        $vehicle = $this->createVehicle();
        $other = $vehicle->replicate();
        $other->license_plate = 'WXYZ34';
        $other->save();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['transmission' => 'Manual', 'passenger_capacity' => 5])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Manual', $vehicle->fresh()->vehicleVersion->transmission);
        $this->assertSame(5, $vehicle->fresh()->vehicleVersion->passenger_capacity);
        $this->assertSame('Automática', $other->fresh()->vehicleVersion->transmission);
        $this->assertSame(4, $other->fresh()->vehicleVersion->passenger_capacity);
    }

    public function test_duplicate_plate_and_invalid_price_are_rejected(): void
    {
        $vehicle = $this->createVehicle();
        $other = $vehicle->replicate();
        $other->license_plate = 'WXYZ34';
        $other->save();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['license_plate' => $other->license_plate, 'daily_rate' => 0])
            ->call('save')
            ->assertHasFormErrors(['license_plate' => 'Ya existe un vehículo con esta patente.', 'daily_rate' => 'min']);

        $this->assertSame('ABCD12', $vehicle->fresh()->license_plate);
    }

    public function test_create_stores_plate_in_uppercase_without_separators(): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->image('vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm(array_replace($this->vehicleCreateForm($photo), ['license_plate' => ' zx-cv.12 ']))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('vehicles', ['license_plate' => 'ZXCV12']);
    }

    public function test_create_rejects_plate_equivalent_to_an_inactive_vehicle(): void
    {
        Storage::fake('public');
        $this->createVehicle()->update(['is_active' => false]);
        $photo = UploadedFile::fake()->image('vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm(array_replace($this->vehicleCreateForm($photo), ['license_plate' => 'ab-cd 12']))
            ->call('create')
            ->assertHasFormErrors(['license_plate' => 'Ya existe un vehículo con esta patente.']);

        $this->assertSame(1, Vehicle::query()->count());
    }

    public function test_create_rejects_plate_made_only_of_separators(): void
    {
        Storage::fake('public');
        $photo = UploadedFile::fake()->image('vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm(array_replace($this->vehicleCreateForm($photo), ['license_plate' => '- . _']))
            ->call('create')
            ->assertHasFormErrors(['license_plate' => 'required']);

        $this->assertSame(0, Vehicle::query()->count());
    }

    public function test_edit_rejects_equivalent_plate_of_another_vehicle_and_accepts_its_own_in_another_format(): void
    {
        $vehicle = $this->createVehicle();
        $other = $vehicle->replicate();
        $other->license_plate = 'WXYZ34';
        $other->save();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['license_plate' => 'wx-yz-34'])
            ->call('save')
            ->assertHasFormErrors(['license_plate' => 'Ya existe un vehículo con esta patente.']);

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['license_plate' => 'ab-cd.12'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('ABCD12', $vehicle->fresh()->license_plate);
        $this->assertSame('WXYZ34', $other->fresh()->license_plate);
    }

    public function test_create_rejects_plate_equivalent_to_a_historical_variant_without_storing_the_photo(): void
    {
        Storage::fake('public');
        $vehicle = $this->createVehicle();
        DB::table('vehicles')->where('id', $vehicle->id)->update(['license_plate' => 'ZX-CV-12']);
        $photo = UploadedFile::fake()->image('vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($photo))
            ->call('create')
            ->assertHasFormErrors(['license_plate' => 'Ya existe un vehículo con esta patente.']);

        $this->assertSame(1, Vehicle::query()->count());
        $this->assertDatabaseMissing('brands', ['name' => 'Hyundai']);
        Storage::disk('public')->assertDirectoryEmpty('vehicles');
    }

    public function test_create_turns_a_concurrent_plate_conflict_into_a_form_error_without_partial_records_or_photo(): void
    {
        Storage::fake('public');
        $vehicle = $this->createVehicle();
        $this->insertConflictingPlateOnce('creating', $vehicle);
        $photo = UploadedFile::fake()->image('vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm($photo))
            ->call('create')
            ->assertHasFormErrors([
                'license_plate' => 'Ya existe un vehículo con esta patente.',
                'image' => 'Vuelve a seleccionar la fotografía.',
            ]);

        $this->assertSame(1, Vehicle::query()->count());
        $this->assertSame(1, VehicleVersion::query()->count());
        $this->assertDatabaseMissing('brands', ['name' => 'Hyundai']);
        $this->assertDatabaseMissing('vehicle_models', ['name' => 'Elantra']);
        Storage::disk('public')->assertDirectoryEmpty('vehicles');
    }

    public function test_create_succeeds_after_a_concurrent_plate_conflict_with_a_new_plate_and_photo(): void
    {
        Storage::fake('public');
        $vehicle = $this->createVehicle();
        $this->insertConflictingPlateOnce('creating', $vehicle);
        $component = Livewire::test(CreateVehicle::class)
            ->fillForm($this->vehicleCreateForm(UploadedFile::fake()->image('first.jpg')))
            ->call('create')
            ->assertHasFormErrors(['license_plate']);

        $component
            ->fillForm(['license_plate' => 'QWER56', 'image' => UploadedFile::fake()->image('second.jpg')])
            ->call('create')
            ->assertHasNoFormErrors();

        $storedPath = Vehicle::query()->where('license_plate', 'QWER56')->firstOrFail()->image;
        $this->assertSame([$storedPath], Storage::disk('public')->files('vehicles'));
    }

    public function test_edit_concurrent_plate_conflict_keeps_the_saved_photo_and_heading(): void
    {
        Storage::fake('public');
        $vehicle = $this->createVehicleWithPhoto('vehicles/current.png');
        $this->insertConflictingPlateOnce('updating', $vehicle);

        $component = Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['license_plate' => 'ZXCV12', 'brand' => 'Hyundai'])
            ->call('save')
            ->assertHasFormErrors(['license_plate' => 'Ya existe un vehículo con esta patente.'])
            ->assertHasNoFormErrors(['image']);

        $this->assertSame('Mercedes-Benz A200 · ABCD12', $component->instance()->getSubheading());
        $this->assertSame('ABCD12', $vehicle->fresh()->license_plate);
        $this->assertSame('vehicles/current.png', $vehicle->fresh()->image);
        $this->assertSame(['vehicles/current.png'], Storage::disk('public')->files('vehicles'));
        $this->assertSame(1, Vehicle::query()->count());
        $this->assertDatabaseMissing('brands', ['name' => 'Hyundai']);
    }

    public function test_edit_concurrent_plate_conflict_deletes_only_the_new_photo_and_allows_saving_again(): void
    {
        Storage::fake('public');
        $vehicle = $this->createVehicleWithPhoto('vehicles/current.png');
        $this->insertConflictingPlateOnce('updating', $vehicle);
        $component = Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->set('data.image', [])
            ->fillForm(['license_plate' => 'ZXCV12', 'image' => UploadedFile::fake()->image('new.png')])
            ->call('save')
            ->assertHasFormErrors([
                'license_plate' => 'Ya existe un vehículo con esta patente.',
                'image' => 'Vuelve a seleccionar la fotografía.',
            ]);

        $this->assertSame(['vehicles/current.png'], Storage::disk('public')->files('vehicles'));

        $component
            ->fillForm(['license_plate' => 'QWER56'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('QWER56', $vehicle->fresh()->license_plate);
        $this->assertSame('vehicles/current.png', $vehicle->fresh()->image);
        $this->assertSame(['vehicles/current.png'], Storage::disk('public')->files('vehicles'));
    }

    public function test_edit_does_not_report_an_unrelated_unique_violation_as_a_duplicate_plate(): void
    {
        $vehicle = $this->createVehicle();
        $violation = (new UniqueConstraintViolationException('pgsql', 'update vehicles', [], new Exception('duplicate key')))
            ->setIndex('vehicles_other_unique');
        Vehicle::updating(fn () => throw $violation);

        $this->expectExceptionObject($violation);

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['daily_rate' => 45000])
            ->call('save');
    }

    public function test_create_reuses_brand_that_differs_only_in_case_and_spacing(): void
    {
        Storage::fake('public');
        $brand = $this->createVehicle()->vehicleVersion->vehicleModel->brand;
        $photo = UploadedFile::fake()->image('vehicle.jpg');

        Livewire::test(CreateVehicle::class)
            ->fillForm(array_replace($this->vehicleCreateForm($photo), [
                'brand' => ' MERCEDES-benz ',
                'model' => 'A200',
                'category' => 'Hatchback',
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, Brand::query()->count());
        $this->assertSame(1, ActivityLog::query()->where('subject_type', 'Brand')->where('action', 'created')->count());
        $this->assertSame('Mercedes-Benz', $brand->fresh()->name);
        $this->assertSame($brand->id, Vehicle::query()->where('license_plate', 'ZXCV12')->firstOrFail()->vehicleVersion->vehicleModel->brand_id);
    }

    public function test_category_conflicts_are_rejected_without_changing_shared_models(): void
    {
        $vehicle = $this->createVehicle();

        Livewire::test(EditVehicle::class, ['record' => $vehicle->id])
            ->fillForm(['category' => 'SUV'])
            ->call('save')
            ->assertHasFormErrors(['category']);

        $this->assertSame('Hatchback', $vehicle->fresh()->vehicleVersion->vehicleModel->vehicleCategory->name);
        $this->assertSame(1, VehicleCategory::count());
    }

    public function test_search_matches_brand_model_and_plate_ignoring_case_and_separators(): void
    {
        $vehicle = $this->createVehicle();

        foreach (['mercedes', 'MERCEDES BENZ', 'Mercedes-Benz', 'a200', 'A-200', 'abcd12', 'AB-CD-12', 'ab cd 12', 'AB.CD.12'] as $search) {
            $this->assertSame([$vehicle->id], Vehicle::query()->search($search)->pluck('id')->all(), $search);
            $this->assertCount(1, VehicleResource::getGlobalSearchResults($search), $search);
        }

        $this->assertCount(0, VehicleResource::getGlobalSearchResults('Toyota'));
        $this->assertSame(0, Vehicle::query()->search('%')->count());
        $this->assertSame(1, Vehicle::query()->search('  ')->count());
    }

    public function test_card_search_filters_results_and_shows_an_empty_state(): void
    {
        $this->createVehicle();

        Livewire::test(ListVehicles::class)
            ->assertSee('ABCD12')
            ->set('search', 'Toyota')
            ->assertDontSee('ABCD12')
            ->assertSee('No se encontraron vehículos')
            ->set('search', 'a-200')
            ->assertSee('ABCD12')
            ->set('search', '')
            ->assertSee('ABCD12');
    }

    public function test_search_resets_pagination(): void
    {
        $vehicle = $this->createVehicle();

        for ($index = 0; $index < 10; $index++) {
            $other = $vehicle->replicate();
            $other->license_plate = 'TEST'.$index;
            $other->save();
        }

        Livewire::test(ListVehicles::class)
            ->call('gotoPage', 2)
            ->assertSet('paginators.page', 2)
            ->set('search', 'ab-cd-12')
            ->assertSet('paginators.page', 1)
            ->assertSee('ABCD12')
            ->assertDontSee('TEST0');
    }

    private function createMaintenance(Vehicle $vehicle, string $title, string $description, string $dueOn, string $status): Maintenance
    {
        $startedAt = in_array($status, ['in_progress', 'completed'], true) ? now()->subHour() : null;

        return Maintenance::create([
            'vehicle_id' => $vehicle->id,
            'user_id' => auth()->id(),
            'title' => $title,
            'description' => $description,
            'due_on' => $dueOn,
            'started_at' => $startedAt,
            'completed_at' => $status === 'completed' ? now() : null,
            'status' => $status,
        ]);
    }

    private function vehicleCreateForm(UploadedFile $image): array
    {
        return [
            'brand' => 'Hyundai',
            'model' => 'Elantra',
            'category' => 'Sedán',
            'year' => 2024,
            'license_plate' => 'ZXCV12',
            'transmission' => 'Manual',
            'fuel_type' => 'Gasolina',
            'passenger_capacity' => 5,
            'luggage_capacity' => 3,
            'daily_rate' => 50000,
            'is_disabled' => false,
            'image' => $image,
        ];
    }

    private function insertConflictingPlateOnce(string $modelEvent, Vehicle $vehicle): void
    {
        $hasInserted = false;

        Vehicle::{$modelEvent}(function () use (&$hasInserted, $vehicle): void {
            if ($hasInserted) {
                return;
            }

            $hasInserted = true;
            DB::table('vehicles')->insert([
                'vehicle_version_id' => $vehicle->vehicle_version_id,
                'year' => 2024,
                'license_plate' => 'ZXCV12',
                'daily_rate' => 35000,
                'is_active' => true,
            ]);
        });
    }

    private function createVehicleWithPhoto(string $path): Vehicle
    {
        Storage::disk('public')->put($path, UploadedFile::fake()->image(basename($path))->get());
        $vehicle = $this->createVehicle();
        $vehicle->update(['image' => $path]);

        return $vehicle;
    }

    private function createVehicle(): Vehicle
    {
        $brand = Brand::create(['name' => 'Mercedes-Benz']);
        $category = VehicleCategory::create(['name' => 'Hatchback']);
        $model = VehicleModel::create([
            'brand_id' => $brand->id,
            'vehicle_category_id' => $category->id,
            'name' => 'A200',
        ]);
        $version = VehicleVersion::create([
            'vehicle_model_id' => $model->id,
            'name' => 'Automática - Gasolina - 4 pasajeros - 4 maletas',
            'transmission' => 'Automática',
            'fuel_type' => 'Gasolina',
            'passenger_capacity' => 4,
            'luggage_capacity' => 4,
        ]);

        return Vehicle::create([
            'vehicle_version_id' => $version->id,
            'year' => 2024,
            'license_plate' => 'ABCD12',
            'daily_rate' => 35000,
            'is_active' => true,
        ]);
    }
}
