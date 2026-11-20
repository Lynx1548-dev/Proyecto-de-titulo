<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['reservation_requests', 'rentals'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->time('start_time')->nullable();
                $table->time('end_time')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['reservation_requests', 'rentals'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['start_time', 'end_time']);
            });
        }
    }
};
