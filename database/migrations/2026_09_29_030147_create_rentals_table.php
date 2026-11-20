<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();

            $table->foreignId('reservation_request_id')
                ->nullable()
                ->unique()
                ->constrained('reservation_requests')
                ->nullOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('customer_id')
                ->constrained('customers')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('vehicle_id')
                ->constrained('vehicles')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('created_by_user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->date('start_date');
            $table->date('end_date');

            $table->decimal('agreed_daily_rate', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);

            $table->string('status', 20)->default('reserved');

            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('returned_at')->nullable();

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE rentals
            ADD CONSTRAINT rentals_dates_check
            CHECK (end_date >= start_date)
        ");

        DB::statement("
            ALTER TABLE rentals
            ADD CONSTRAINT rentals_daily_rate_check
            CHECK (agreed_daily_rate > 0)
        ");

        DB::statement("
            ALTER TABLE rentals
            ADD CONSTRAINT rentals_discount_check
            CHECK (discount >= 0)
        ");

        DB::statement("
            ALTER TABLE rentals
            ADD CONSTRAINT rentals_status_check
            CHECK (
                status IN (
                    'reserved',
                    'active',
                    'completed',
                    'cancelled'
                )
            )
        ");

        DB::statement("
            ALTER TABLE rentals
            ADD CONSTRAINT rentals_delivery_status_check
            CHECK (
                (
                    status = 'reserved'
                    AND delivered_at IS NULL
                    AND returned_at IS NULL
                )
                OR
                (
                    status = 'active'
                    AND delivered_at IS NOT NULL
                    AND returned_at IS NULL
                )
                OR
                (
                    status = 'completed'
                    AND delivered_at IS NOT NULL
                    AND returned_at IS NOT NULL
                )
                OR
                status = 'cancelled'
            )
        ");

        DB::statement("
            ALTER TABLE rentals
            ADD CONSTRAINT rentals_returned_at_check
            CHECK (
                returned_at IS NULL
                OR delivered_at IS NULL
                OR returned_at >= delivered_at
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('rentals');
    }
};