<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();

            $table->foreignId('vehicle_version_id')
                ->constrained('vehicle_versions')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->unsignedSmallInteger('year');
            $table->string('license_plate', 20)->unique();
            $table->string('color', 50)->nullable();
            $table->unsignedInteger('odometer_km')->default(0);
            $table->decimal('daily_rate', 10, 2);
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE vehicles
            ADD CONSTRAINT vehicles_year_check
            CHECK (year >= 1900)
        ");

        DB::statement("
            ALTER TABLE vehicles
            ADD CONSTRAINT vehicles_daily_rate_check
            CHECK (daily_rate > 0)
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};