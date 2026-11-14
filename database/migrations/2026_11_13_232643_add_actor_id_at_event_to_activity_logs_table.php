<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('actor_id_at_event')->nullable();
        });

        DB::table('activity_logs')
            ->whereNotNull('actor_id')
            ->update(['actor_id_at_event' => DB::raw('actor_id')]);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fill_activity_log_actor_id_at_event() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                NEW.actor_id_at_event := NEW.actor_id;
                RETURN NEW;
            END;
            $$;

            CREATE TRIGGER fill_activity_log_actor_id_at_event
                BEFORE INSERT ON activity_logs
                FOR EACH ROW
                WHEN (NEW.actor_id_at_event IS NULL AND NEW.actor_id IS NOT NULL)
                EXECUTE FUNCTION fill_activity_log_actor_id_at_event();
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::transaction(function (): void {
            DB::statement('LOCK TABLE activity_logs IN ACCESS EXCLUSIVE MODE');

            if (DB::table('activity_logs')->whereNull('actor_id')->whereNotNull('actor_id_at_event')->exists()) {
                throw new RuntimeException('Cannot remove historical actor IDs for deleted accounts. Roll back the application code and keep this migration applied.');
            }

            DB::statement('DROP TRIGGER fill_activity_log_actor_id_at_event ON activity_logs');
            DB::statement('DROP FUNCTION fill_activity_log_actor_id_at_event()');

            Schema::table('activity_logs', function (Blueprint $table) {
                $table->dropColumn('actor_id_at_event');
            });
        });
    }
};
