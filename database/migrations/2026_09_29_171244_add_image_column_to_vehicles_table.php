<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Preserve this historical entry; the 162730 migration already adds image.
     */
    public function up(): void {}

    /**
     * The 162730 migration owns the image column and its rollback.
     */
    public function down(): void {}
};
