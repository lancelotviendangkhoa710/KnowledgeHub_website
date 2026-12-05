<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ACT-DB-01: a user marked a course (published article) as completed.
 *
 * One row per user and article. Feeds the profile heatmap and history together with completed
 * roadmap steps, so a course counts even when it is not part of any roadmap.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('article_completions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('article_id');
            $table->timestampTz('completed_at');
            $table->timestampsTz();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('article_id')->references('id')->on('articles')->cascadeOnDelete();
            $table->unique(['user_id', 'article_id']);
            $table->index(['user_id', 'completed_at']);
        });
        DB::statement('ALTER TABLE article_completions ENABLE ROW LEVEL SECURITY');
    }

    public function down(): void
    {
        Schema::dropIfExists('article_completions');
    }
};
