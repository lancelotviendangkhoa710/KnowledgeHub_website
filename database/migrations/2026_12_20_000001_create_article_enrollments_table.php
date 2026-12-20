<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        Schema::create('article_enrollments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('article_id')->constrained('articles')->cascadeOnDelete();
            $table->timestampTz('started_at');
            $table->timestampsTz();
            $table->unique(['user_id', 'article_id']);
        });
        DB::statement('ALTER TABLE article_enrollments ENABLE ROW LEVEL SECURITY');
        if (DB::table('pg_roles')->where('rolname', 'knowledgehub_app')->exists()) {
            DB::statement('CREATE POLICY article_enrollments_app_access ON article_enrollments FOR ALL TO knowledgehub_app USING (true) WITH CHECK (true)');
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('article_enrollments');
    }
};
