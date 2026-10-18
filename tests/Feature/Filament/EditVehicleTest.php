<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Brand;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Models\VehicleModel;
use App\Models\VehicleVersion;
use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EditVehicleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resetTestSchema();

        // The production migrations use PostgreSQL-only ALTER TABLE constraints.
        // Keep these UI tests isolated in the configured in-memory SQLite database.
        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_09_29_030050_create_brands_table.php',
            '2026_09_29_030058_create_vehicle_categories_table.php',
            '2026_09_29_030107_create_vehicle_models_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        Schema::create('vehicle_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_model_id')->constrained();
            $table->string('name', 120);
            $table->string('transmission', 50);
            $table->string('fuel_type', 50);
            $table->integer('passenger_capacity');
            $table->integer('luggage_capacity')->nullable();
            $table->unique(['vehicle_model_id', 'name']);
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_version_id')->constrained();
            $table->integer('year');
            $table->string('license_plate', 20)->unique();
            $table->string('color', 50)->nullable();
            $table->integer('odometer_km')->default(0);
            $table->decimal('daily_rate', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->string('image')->nullable();
            $table->timestamps();
        });

        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id');
            $table->string('status');
        });
        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id');
            $table->string('status');
            $table->date('due_on')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
            $table->timestamp('blocked_from')->nullable();
            $table->timestamp('blocked_until')->nullable();
        });

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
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

    public function test_price_and_status_can_be_saved_without_replacing_the_version(): void
    {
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
            ->assertHasFormErrors(['license_plate' => 'unique', 'daily_rate' => 'min']);

        $this->assertSame('ABCD12', $vehicle->fresh()->license_plate);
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
