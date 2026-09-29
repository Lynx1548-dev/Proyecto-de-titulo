<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenances', function (Blueprint $table) {
            $table->id();

            $table->foreignId('vehicle_id')
                ->constrained('vehicles')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->string('title', 150);
            $table->text('description')->nullable();

            $table->date('due_on');

            $table->timestamp('blocked_from')->nullable();
            $table->timestamp('blocked_until')->nullable();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->unsignedInteger('odometer_km')->nullable();

            $table->string('status', 20)->default('scheduled');

            $table->timestamps();
        });

        DB::statement("
            ALTER TABLE maintenances
            ADD CONSTRAINT maintenances_blocked_period_check
            CHECK (
                (
                    blocked_from IS NULL
                    AND blocked_until IS NULL
                )
                OR
                (
                    blocked_from IS NOT NULL
                    AND blocked_until IS NOT NULL
                    AND blocked_until >= blocked_from
                )
            )
        ");

        DB::statement("
            ALTER TABLE maintenances
            ADD CONSTRAINT maintenances_status_check
            CHECK (
                status IN (
                    'scheduled',
                    'in_progress',
                    'completed',
                    'cancelled'
                )
            )
        ");

        DB::statement("
            ALTER TABLE maintenances
            ADD CONSTRAINT maintenances_completed_check
            CHECK (
                status <> 'completed'
                OR completed_at IS NOT NULL
            )
        ");

        DB::statement("
            ALTER TABLE maintenances
            ADD CONSTRAINT maintenances_completed_at_check
            CHECK (
                completed_at IS NULL
                OR started_at IS NULL
                OR completed_at >= started_at
            )
        ");
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenances');
    }
};