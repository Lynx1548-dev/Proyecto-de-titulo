<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_drivers', function (Blueprint $table) {
            $table->foreignId('rental_id')
                ->constrained('rentals')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('customer_id')
                ->constrained('customers')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->primary(['rental_id', 'customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_drivers');
    }
};