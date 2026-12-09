<?php

namespace Database\Seeders;

use App\Models\AssessmentQuestion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ASM-01: sample published placement-test questions (assessment-questions.json), authored by the
 * first admin. Skips questions whose prompt already exists, so it can run more than once.
 *
 *   php artisan db:seed --class=AssessmentQuestionSeeder
 */
class AssessmentQuestionSeeder extends Seeder
{
    public function run(): void
    {
        $authorId = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('roles.name', 'admin')
            ->value('user_roles.user_id');
        if ($authorId === null) {
            $this->command?->warn('No admin user: assessment questions not seeded.');

            return;
        }

        $rows = json_decode((string) file_get_contents(__DIR__.'/assessment-questions.json'), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($rows, $authorId): void {
            foreach ($rows as $row) {
                if (AssessmentQuestion::query()->where('track', $row['track'])->where('prompt', $row['prompt'])->exists()) {
                    continue;
                }
                $id = (string) Str::uuid();
                DB::table('assessment_questions')->insert([
                    'id' => $id, 'author_id' => $authorId, 'track' => $row['track'], 'skill' => $row['skill'],
                    'level' => $row['level'], 'prompt' => $row['prompt'], 'explanation' => $row['explanation'],
                    'status' => AssessmentQuestion::STATUS_PUBLISHED, 'published_at' => now(),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                foreach ($row['options'] as $index => [$body, $correct]) {
                    DB::table('assessment_options')->insert([
                        'id' => (string) Str::uuid(), 'question_id' => $id, 'position' => $index + 1,
                        'body' => $body, 'is_correct' => $correct,
                    ]);
                }
            }
        });
    }
}
