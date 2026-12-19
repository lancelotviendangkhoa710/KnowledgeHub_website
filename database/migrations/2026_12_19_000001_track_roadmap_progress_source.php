<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_progress', function (Blueprint $table): void {
            $table->string('status_source', 20)->nullable();
        });
        DB::statement("ALTER TABLE learning_progress ADD CONSTRAINT learning_progress_source_check CHECK (status_source IS NULL OR status_source IN ('manual', 'course'))");
        DB::table('learning_progress')->where('status', 'completed')->update(['status_source' => 'manual']);

        DB::statement("INSERT INTO learning_progress (id, roadmap_item_id, status, completed_at, updated_at, status_source)
            SELECT gen_random_uuid(), ri.id, 'completed', ac.completed_at, NOW(), 'course'
            FROM roadmap_items ri
            JOIN learning_roadmaps lr ON lr.id = ri.roadmap_id
            JOIN article_completions ac ON ac.user_id = lr.user_id AND ac.article_id = ri.article_id
            WHERE ri.status IN ('pending', 'in_progress')
              AND NOT EXISTS (SELECT 1 FROM learning_progress lp WHERE lp.roadmap_item_id = ri.id)
            ON CONFLICT (roadmap_item_id) DO NOTHING");
        DB::statement("UPDATE learning_progress lp SET status = 'completed', completed_at = ac.completed_at,
                updated_at = NOW(), status_source = 'course'
            FROM roadmap_items ri
            JOIN learning_roadmaps lr ON lr.id = ri.roadmap_id
            JOIN article_completions ac ON ac.user_id = lr.user_id AND ac.article_id = ri.article_id
            WHERE lp.roadmap_item_id = ri.id AND ri.status IN ('pending', 'in_progress')
              AND lp.status IN ('pending', 'in_progress')");
        DB::statement("UPDATE roadmap_items ri SET status = 'completed'
            FROM learning_roadmaps lr
            JOIN article_completions ac ON ac.user_id = lr.user_id
            WHERE ri.roadmap_id = lr.id AND ri.article_id = ac.article_id
              AND ri.status IN ('pending', 'in_progress')
              AND EXISTS (SELECT 1 FROM learning_progress lp
                          WHERE lp.roadmap_item_id = ri.id AND lp.status = 'completed' AND lp.status_source = 'course')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE learning_progress DROP CONSTRAINT IF EXISTS learning_progress_source_check');
        Schema::table('learning_progress', function (Blueprint $table): void {
            $table->dropColumn('status_source');
        });
    }
};
