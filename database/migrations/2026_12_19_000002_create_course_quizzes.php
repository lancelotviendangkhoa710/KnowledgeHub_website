<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_quizzes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('article_id')->unique();
            $table->uuid('published_version_id')->nullable();
            $table->timestampsTz();
            $table->foreign('article_id')->references('id')->on('articles')->cascadeOnDelete();
        });

        Schema::create('course_quiz_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('quiz_id');
            $table->unsignedInteger('version_no');
            $table->uuid('created_by');
            $table->timestampTz('created_at');
            $table->foreign('quiz_id')->references('id')->on('course_quizzes')->cascadeOnDelete();
            $table->foreign('created_by')->references('id')->on('users');
            $table->unique(['quiz_id', 'version_no']);
        });
        Schema::table('course_quizzes', function (Blueprint $table): void {
            $table->foreign('published_version_id')->references('id')->on('course_quiz_versions');
        });

        Schema::create('course_quiz_questions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('version_id');
            $table->unsignedSmallInteger('position');
            $table->text('prompt');
            $table->text('explanation');
            $table->foreign('version_id')->references('id')->on('course_quiz_versions')->cascadeOnDelete();
            $table->unique(['version_id', 'position']);
        });

        Schema::create('course_quiz_options', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('question_id');
            $table->unsignedSmallInteger('position');
            $table->string('body', 500);
            $table->boolean('is_correct');
            $table->foreign('question_id')->references('id')->on('course_quiz_questions')->cascadeOnDelete();
            $table->unique(['question_id', 'position']);
        });

        Schema::create('course_quiz_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('article_id');
            $table->uuid('version_id');
            $table->uuid('user_id');
            $table->unsignedSmallInteger('correct_count');
            $table->unsignedSmallInteger('question_count');
            $table->boolean('passed');
            $table->jsonb('answers');
            $table->timestampTz('submitted_at');
            $table->foreign('article_id')->references('id')->on('articles')->cascadeOnDelete();
            $table->foreign('version_id')->references('id')->on('course_quiz_versions');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['user_id', 'article_id', 'passed']);
        });
        foreach (['course_quizzes', 'course_quiz_versions', 'course_quiz_questions', 'course_quiz_options', 'course_quiz_attempts'] as $name) {
            DB::statement("ALTER TABLE {$name} ENABLE ROW LEVEL SECURITY");
            if (DB::table('pg_roles')->where('rolname', 'knowledgehub_app')->exists()) {
                DB::statement("CREATE POLICY {$name}_app_access ON {$name} FOR ALL TO knowledgehub_app USING (true) WITH CHECK (true)");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_quiz_attempts');
        Schema::dropIfExists('course_quiz_options');
        Schema::dropIfExists('course_quiz_questions');
        Schema::table('course_quizzes', fn (Blueprint $table) => $table->dropForeign(['published_version_id']));
        Schema::dropIfExists('course_quiz_versions');
        Schema::dropIfExists('course_quizzes');
    }
};
