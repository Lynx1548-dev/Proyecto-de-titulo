<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table($this->tokenTable())->delete();
    }

    /** Reset tokens must also be invalidated before reverting to the previous reset flow. */
    public function down(): void
    {
        DB::table($this->tokenTable())->delete();
    }

    private function tokenTable(): string
    {
        $broker = config('auth.defaults.passwords');

        return config("auth.passwords.{$broker}.table");
    }
};
