<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ASM-02: one finished placement test of a user, with the level it placed them at.
 *
 * `results` keeps the graded snapshot (per level, per skill, reviewed answers) so an old attempt
 * still reads the same after questions are edited or archived.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('assessment_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('track', 40);
            $table->string('level', 20);
            $table->unsignedSmallInteger('score');
            $table->unsignedSmallInteger('correct_count');
            $table->unsignedSmallInteger('question_count');
            $table->jsonb('results');
            $table->timestampsTz();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->index(['user_id', 'created_at']);
        });
        DB::statement("ALTER TABLE assessment_attempts ADD CONSTRAINT assessment_attempts_level_check CHECK (level IN ('beginner', 'intermediate', 'advanced'))");
        DB::statement('ALTER TABLE assessment_attempts ADD CONSTRAINT assessment_attempts_score_check CHECK (score <= 100 AND correct_count <= question_count)');
        DB::statement('ALTER TABLE assessment_attempts ENABLE ROW LEVEL SECURITY');
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_attempts');
    }
};
