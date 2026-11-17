<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Fails without changing data while equivalent plates or brands still exist.
     */
    public function up(): void
    {
        DB::statement("
            CREATE UNIQUE INDEX vehicles_license_plate_normalized_unique
            ON vehicles (UPPER(REPLACE(REPLACE(REPLACE(REPLACE(license_plate, ' ', ''), '-', ''), '.', ''), '_', '')))
        ");

        DB::statement('
            CREATE UNIQUE INDEX brands_name_normalized_unique
            ON brands (LOWER(TRIM(name)))
        ');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS vehicles_license_plate_normalized_unique');
        DB::statement('DROP INDEX IF EXISTS brands_name_normalized_unique');
    }
};
