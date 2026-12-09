<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ASM-01: question bank for the placement test, written by contributors.
 *
 * One question belongs to a career track (data-engineer, software-engineer), a skill and a level.
 * Lifecycle follows articles: draft -> published -> archived. Only published questions are used.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('assessment_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('author_id');
            $table->string('track', 40);
            $table->string('skill', 80);
            $table->string('level', 20);
            $table->text('prompt');
            $table->text('explanation')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->foreign('author_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['track', 'status', 'level']);
            $table->index(['author_id', 'updated_at']);
        });
        DB::statement("ALTER TABLE assessment_questions ADD CONSTRAINT assessment_questions_level_check CHECK (level IN ('beginner', 'intermediate', 'advanced'))");
        DB::statement("ALTER TABLE assessment_questions ADD CONSTRAINT assessment_questions_status_check CHECK (status IN ('draft', 'published', 'archived'))");
        DB::statement('ALTER TABLE assessment_questions ENABLE ROW LEVEL SECURITY');

        Schema::create('assessment_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('question_id');
            $table->unsignedSmallInteger('position');
            $table->string('body', 300);
            $table->boolean('is_correct')->default(false);
            $table->foreign('question_id')->references('id')->on('assessment_questions')->cascadeOnDelete();
            $table->unique(['question_id', 'position']);
        });
        DB::statement('ALTER TABLE assessment_options ENABLE ROW LEVEL SECURITY');
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_options');
        Schema::dropIfExists('assessment_questions');
    }
};
