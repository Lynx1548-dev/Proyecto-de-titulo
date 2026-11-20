<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_versions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('vehicle_model_id')
                ->constrained('vehicle_models')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->string('name', 120);
            $table->string('transmission', 50);
            $table->string('fuel_type', 50);

            $table->unsignedInteger('passenger_capacity');
            $table->unsignedInteger('luggage_capacity')->nullable();

            $table->unique(['vehicle_model_id', 'name']);

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE vehicle_versions
            ADD CONSTRAINT vehicle_versions_passenger_capacity_check
            CHECK (passenger_capacity > 0)
        ");

        DB::statement("
            ALTER TABLE vehicle_versions
            ADD CONSTRAINT vehicle_versions_luggage_capacity_check
            CHECK (
                luggage_capacity IS NULL
                OR luggage_capacity >= 0
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_versions');
    }
};