<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rental_charges', function (Blueprint $table) {
            $table->id();

            $table->foreignId('rental_id')
                ->constrained('rentals')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->string('type', 50);
            $table->text('description')->nullable();
            $table->decimal('amount', 10, 2);

            $table->string('status', 20)->default('pending');

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE rental_charges
            ADD CONSTRAINT rental_charges_amount_check
            CHECK (amount > 0)
        ");

        DB::statement("
            ALTER TABLE rental_charges
            ADD CONSTRAINT rental_charges_status_check
            CHECK (
                status IN (
                    'pending',
                    'confirmed',
                    'cancelled'
                )
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('rental_charges');
    }
};