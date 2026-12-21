<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('daily_user_visits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('visit_date');
            $table->unique(['user_id', 'visit_date']);
            $table->index('visit_date');
        });
        Schema::create('visit_tracking_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestampTz('started_at');
        });
        DB::table('visit_tracking_settings')->insert(['id' => (string) Str::uuid(), 'started_at' => now()]);
        DB::statement('ALTER TABLE daily_user_visits ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE visit_tracking_settings ENABLE ROW LEVEL SECURITY');
        if (DB::table('pg_roles')->where('rolname', 'knowledgehub_app')->exists()) {
            DB::statement('GRANT SELECT, INSERT ON daily_user_visits TO knowledgehub_app');
            DB::statement('GRANT SELECT ON visit_tracking_settings TO knowledgehub_app');
            DB::statement('CREATE POLICY daily_user_visits_app ON daily_user_visits FOR ALL TO knowledgehub_app USING (true) WITH CHECK (true)');
            DB::statement('CREATE POLICY visit_tracking_settings_app ON visit_tracking_settings FOR SELECT TO knowledgehub_app USING (true)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_user_visits');
        Schema::dropIfExists('visit_tracking_settings');
    }
};
