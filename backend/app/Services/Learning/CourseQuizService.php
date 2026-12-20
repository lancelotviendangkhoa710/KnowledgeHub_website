<?php

namespace App\Services\Learning;

use App\Models\Article;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CourseQuizService
{
    public function validateQuestions(array $questions): array
    {
        $validator = Validator::make(['questions' => $questions], [
            'questions' => ['required', 'array', 'min:5', 'max:10'],
            'questions.*.prompt' => ['required', 'string', 'min:5', 'max:1000'],
            'questions.*.explanation' => ['required', 'string', 'min:3', 'max:1000'],
            'questions.*.options' => ['required', 'array', 'size:4'],
            'questions.*.options.*' => ['required', 'string', 'min:1', 'max:500'],
            'questions.*.correct_index' => ['required', 'integer', 'between:0,3'],
        ]);
        $validator->after(function ($validator) use ($questions): void {
            $prompts = [];
            foreach ($questions as $index => $question) {
                if (! is_array($question)) {
                    continue;
                }
                $prompt = mb_strtolower(trim((string) ($question['prompt'] ?? '')));
                if ($prompt !== '' && in_array($prompt, $prompts, true)) {
                    $validator->errors()->add("questions.{$index}.prompt", 'Questions must be distinct.');
                }
                $prompts[] = $prompt;
                $options = $question['options'] ?? [];
                if (is_array($options) && count($options) === 4
                    && count(array_unique(array_map(fn ($value) => mb_strtolower(trim((string) $value)), $options))) !== 4) {
                    $validator->errors()->add("questions.{$index}.options", 'Options must be distinct.');
                }
            }
        });
        return $validator->validate()['questions'];
    }

    public function save(Article $article, User $actor, array $questions): array
    {
        $questions = $this->validateQuestions($questions);
        return DB::transaction(function () use ($article, $actor, $questions): array {
            DB::table('articles')->where('id', $article->id)->lockForUpdate()->first();
            $quiz = DB::table('course_quizzes')->where('article_id', $article->id)->lockForUpdate()->first();
            if ($quiz === null) {
                $quizId = (string) Str::uuid();
                DB::table('course_quizzes')->insert([
                    'id' => $quizId, 'article_id' => $article->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                $quizId = $quiz->id;
            }
            $versionNo = (int) DB::table('course_quiz_versions')->where('quiz_id', $quizId)->max('version_no') + 1;
            $versionId = (string) Str::uuid();
            DB::table('course_quiz_versions')->insert([
                'id' => $versionId, 'quiz_id' => $quizId, 'version_no' => $versionNo,
                'created_by' => $actor->id, 'created_at' => now(),
            ]);
            foreach ($questions as $index => $question) {
                $questionId = (string) Str::uuid();
                DB::table('course_quiz_questions')->insert([
                    'id' => $questionId, 'version_id' => $versionId, 'position' => $index + 1,
                    'prompt' => $question['prompt'], 'explanation' => $question['explanation'],
                ]);
                foreach ($question['options'] as $position => $option) {
                    DB::table('course_quiz_options')->insert([
                        'id' => (string) Str::uuid(), 'question_id' => $questionId,
                        'position' => $position + 1, 'body' => $option,
                        'is_correct' => $position === $question['correct_index'],
                    ]);
                }
            }
            return $this->version($versionId, true);
        });
    }

    public function publish(Article $article): array
    {
        return DB::transaction(function () use ($article): array {
            $quiz = DB::table('course_quizzes')->where('article_id', $article->id)->lockForUpdate()->first();
            abort_if($quiz === null, 404);
            $latest = DB::table('course_quiz_versions')->where('quiz_id', $quiz->id)
                ->orderByDesc('version_no')->first();
            abort_if($latest === null, 404);
            DB::table('course_quizzes')->where('id', $quiz->id)->update([
                'published_version_id' => $latest->id, 'updated_at' => now(),
            ]);
            return $this->version($latest->id, true);
        });
    }

    public function latest(Article $article): ?array
    {
        $versionId = DB::table('course_quiz_versions as v')->join('course_quizzes as q', 'q.id', '=', 'v.quiz_id')
            ->where('q.article_id', $article->id)->orderByDesc('v.version_no')->value('v.id');
        return $versionId ? $this->version($versionId, true) : null;
    }

    public function published(Article $article, ?User $user): ?array
    {
        if (! $article->isPublished()) {
            return null;
        }
        $versionId = DB::table('course_quizzes')->where('article_id', $article->id)->value('published_version_id');
        if ($versionId === null) {
            return null;
        }
        $quiz = $this->version($versionId, false);
        $quiz['passed'] = $user !== null && $this->hasPassed($user, $article);
        return $quiz;
    }

    public function hasPublishedQuiz(Article $article): bool
    {
        return DB::table('course_quizzes')->where('article_id', $article->id)
            ->whereNotNull('published_version_id')->exists();
    }

    public function hasPassed(User $user, Article $article): bool
    {
        return DB::table('course_quiz_attempts')->where('user_id', $user->id)
            ->where('article_id', $article->id)->where('passed', true)->exists();
    }

    public function submit(Article $article, User $user, array $answers): array
    {
        return DB::transaction(function () use ($article, $user, $answers): array {
            $quiz = DB::table('course_quizzes')->where('article_id', $article->id)->first();
            abort_if($quiz === null || $quiz->published_version_id === null, 404);
            $version = $this->version($quiz->published_version_id, true);
            $questionIds = array_column($version['questions'], 'id');
            abort_unless(count($answers) === count($questionIds)
                && array_diff(array_keys($answers), $questionIds) === []
                && array_diff($questionIds, array_keys($answers)) === [], 422);
            $correct = 0;
            $review = [];
            foreach ($version['questions'] as $question) {
                $selected = $answers[$question['id']];
                $optionIds = array_column($question['options'], 'id');
                abort_unless(in_array($selected, $optionIds, true), 422);
                $right = collect($question['options'])->firstWhere('is_correct', true);
                $isCorrect = $selected === $right['id'];
                $correct += (int) $isCorrect;
                $review[] = ['question_id' => $question['id'], 'selected_option_id' => $selected,
                    'correct_option_id' => $right['id'], 'is_correct' => $isCorrect,
                    'explanation' => $question['explanation']];
            }
            $count = count($questionIds);
            $passed = 10 * $correct > 7 * $count;
            DB::table('course_quiz_attempts')->insert([
                'id' => (string) Str::uuid(), 'article_id' => $article->id,
                'version_id' => $version['id'], 'user_id' => $user->id,
                'correct_count' => $correct, 'question_count' => $count,
                'passed' => $passed, 'answers' => json_encode($answers, JSON_THROW_ON_ERROR),
                'submitted_at' => now(),
            ]);
            return ['correct_count' => $correct, 'question_count' => $count,
                'passed' => $passed, 'ever_passed' => $passed || $this->hasPassed($user, $article),
                'review' => $review];
        });
    }

    private function version(string $versionId, bool $withAnswers): array
    {
        $version = DB::table('course_quiz_versions')->where('id', $versionId)->first();
        $questions = DB::table('course_quiz_questions')->where('version_id', $versionId)
            ->orderBy('position')->get();
        $options = DB::table('course_quiz_options')->whereIn('question_id', $questions->pluck('id'))
            ->orderBy('position')->get()->groupBy('question_id');
        return ['id' => $versionId, 'version_no' => $version->version_no,
            'questions' => $questions->map(function ($question) use ($options, $withAnswers): array {
                $row = ['id' => $question->id, 'prompt' => $question->prompt,
                    'options' => $options->get($question->id, collect())->map(function ($option) use ($withAnswers): array {
                        $item = ['id' => $option->id, 'body' => $option->body];
                        if ($withAnswers) {
                            $item['is_correct'] = $option->is_correct;
                        }
                        return $item;
                    })->values()->all()];
                if ($withAnswers) {
                    $row['explanation'] = $question->explanation;
                }
                return $row;
            })->all()];
    }
}
