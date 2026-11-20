<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservation_requests', function (Blueprint $table) {
            $table->string('resolution_source', 32)->nullable();
        });

        DB::table('reservation_requests')->whereIn('status', ['approved', 'rejected'])->update(['resolution_source' => 'manual']);
        DB::statement('ALTER TABLE reservation_requests DROP CONSTRAINT reservation_requests_resolution_check');
        DB::statement(<<<'SQL'
            ALTER TABLE reservation_requests
            ADD CONSTRAINT reservation_requests_resolution_check
            CHECK (
                (
                    status = 'pending'
                    AND resolved_by_user_id IS NULL
                    AND resolved_at IS NULL
                    AND resolution_source IS NULL
                )
                OR
                (
                    status = 'approved'
                    AND resolved_by_user_id IS NOT NULL
                    AND resolved_at IS NOT NULL
                    AND resolution_source = 'manual'
                )
                OR
                (
                    status = 'rejected'
                    AND resolved_at IS NOT NULL
                    AND (
                        (resolved_by_user_id IS NOT NULL AND resolution_source = 'manual')
                        OR
                        (resolved_by_user_id IS NULL AND resolution_source = 'automatic_timeout')
                    )
                )
            )
            SQL);
    }

    public function down(): void
    {
        if (DB::table('reservation_requests')->where('resolution_source', 'automatic_timeout')->exists()) {
            throw new RuntimeException('No se puede revertir R22: existen rechazos automáticos que la restricción anterior no permite conservar.');
        }

        DB::statement('ALTER TABLE reservation_requests DROP CONSTRAINT reservation_requests_resolution_check');
        DB::statement(<<<'SQL'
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
            SQL);
        Schema::table('reservation_requests', function (Blueprint $table) {
            $table->dropColumn('resolution_source');
        });
    }
};
