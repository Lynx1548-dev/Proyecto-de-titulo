<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->id();

            $table->foreignId('brand_id')
                ->constrained('brands')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('vehicle_category_id')
                ->constrained('vehicle_categories')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->string('name', 120);

            $table->unique(['brand_id', 'name']);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_models');
    }
};