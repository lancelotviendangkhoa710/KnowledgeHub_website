<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_course_drafts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('author_id');
            $table->uuid('article_id')->nullable();
            $table->string('topic', 200);
            $table->string('goal', 500);
            $table->string('level', 20);
            $table->string('language', 30);
            $table->text('notes')->default('');
            $table->string('playlist_id', 100);
            $table->string('playlist_title', 200);
            $table->jsonb('excluded_video_ids')->default('[]');
            $table->string('status', 20)->default('queued');
            $table->string('phase', 20)->default('scan');
            $table->string('page_token', 256)->nullable();
            $table->unsignedInteger('scanned_count')->default(0);
            $table->unsignedInteger('summary_cursor')->default(0);
            $table->jsonb('summaries')->default('[]');
            $table->string('title', 200)->nullable();
            $table->text('summary')->nullable();
            $table->jsonb('questions')->nullable();
            $table->string('error_code', 60)->nullable();
            $table->uuid('processing_token')->nullable();
            $table->timestampTz('lease_until')->nullable();
            $table->timestampsTz();
            $table->foreign('author_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('article_id')->references('id')->on('articles')->nullOnDelete();
            $table->index(['author_id', 'updated_at']);
        });
        DB::statement("ALTER TABLE agent_course_drafts ADD CONSTRAINT agent_course_drafts_status_check CHECK (status IN ('queued', 'processing', 'needs_input', 'ready', 'failed', 'published'))");
        DB::statement("ALTER TABLE agent_course_drafts ADD CONSTRAINT agent_course_drafts_phase_check CHECK (phase IN ('scan', 'summarize', 'reduce', 'finalize'))");

        Schema::create('agent_course_draft_videos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('draft_id');
            $table->unsignedInteger('position');
            $table->string('video_id', 11);
            $table->string('title', 200);
            $table->string('description', 500)->default('');
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->boolean('available');
            $table->boolean('excluded')->default(false);
            $table->foreign('draft_id')->references('id')->on('agent_course_drafts')->cascadeOnDelete();
            $table->unique(['draft_id', 'position']);
        });

        Schema::create('course_video_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('article_id');
            $table->unsignedInteger('position');
            $table->string('video_id', 11);
            $table->string('title', 200);
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->foreign('article_id')->references('id')->on('articles')->cascadeOnDelete();
            $table->unique(['article_id', 'position']);
        });
        foreach (['agent_course_drafts', 'agent_course_draft_videos', 'course_video_items'] as $name) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            if (DB::table('pg_roles')->where('rolname', 'knowledgehub_app')->exists()) {
                DB::statement("CREATE POLICY {$name}_app_access ON {$name} FOR ALL TO knowledgehub_app USING (true) WITH CHECK (true)");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_video_items');
        Schema::dropIfExists('agent_course_draft_videos');
        Schema::dropIfExists('agent_course_drafts');
    }
};
