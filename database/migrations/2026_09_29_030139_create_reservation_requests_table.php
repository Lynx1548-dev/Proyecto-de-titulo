<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservation_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('vehicle_id')
                ->constrained('vehicles')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->string('contact_first_name', 150);
            $table->string('contact_last_name', 150);
            $table->string('contact_rut', 20);
            $table->string('contact_email', 255);
            $table->string('contact_phone', 30);

            $table->date('start_date');
            $table->date('end_date');

            $table->string('status', 20)->default('pending');

            $table->foreignId('resolved_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete()
                ->cascadeOnUpdate();

            $table->timestamp('resolved_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE reservation_requests
            ADD CONSTRAINT reservation_requests_dates_check
            CHECK (end_date >= start_date)
        ");

        DB::statement("
            ALTER TABLE reservation_requests
            ADD CONSTRAINT reservation_requests_status_check
            CHECK (status IN ('pending', 'approved', 'rejected'))
        ");

        DB::statement("
            ALTER TABLE reservation_requests
            ADD CONSTRAINT reservation_requests_resolution_check
            CHECK (
                (
                    status = 'pending'
                    AND resolved_by_user_id IS NULL
                    AND resolved_at IS NULL
                )
                OR
                (
                    status IN ('approved', 'rejected')
                    AND resolved_by_user_id IS NOT NULL
                    AND resolved_at IS NOT NULL
                )
            )
        ");

        DB::statement("
            ALTER TABLE reservation_requests
            ADD CONSTRAINT reservation_requests_rejection_reason_check
            CHECK (
                (
                    status = 'rejected'
                    AND rejection_reason IS NOT NULL
                )
                OR
                (
                    status <> 'rejected'
                    AND rejection_reason IS NULL
                )
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_requests');
    }
};