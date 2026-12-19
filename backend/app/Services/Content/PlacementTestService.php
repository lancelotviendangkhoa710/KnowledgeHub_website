<?php

namespace App\Services\Content;

use App\Models\AssessmentAttempt;
use App\Models\AssessmentQuestion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * ASM-02: placement test for newcomers, built from published questions of one career track.
 *
 * Placement is rule based, no AI: a level is "passed" at PASS_RATE correct answers. The user starts
 * at the first level they did not pass (passing beginner -> intermediate, passing beginner and
 * intermediate -> advanced). The result points to the matching roadmap template.
 */
class PlacementTestService
{
    public const PER_LEVEL = 4;

    public const MIN_PER_LEVEL = 2;

    public const PASS_RATE = 0.6;

    /** Roadmap template level used by the frontend templates (data/roadmapTemplates.ts). */
    public const TEMPLATE_LEVEL = ['beginner' => 'foundation', 'intermediate' => 'intermediate', 'advanced' => 'senior'];

    /** @return list<array{key: string, label: string, field: string, counts: array<string, int>, ready: bool, question_count: int}> */
    public function tracks(): array
    {
        $counts = AssessmentQuestion::query()
            ->where('status', AssessmentQuestion::STATUS_PUBLISHED)
            ->selectRaw('track, level, count(*) as total')
            ->groupBy('track', 'level')
            ->get();

        $result = [];
        foreach (AssessmentQuestion::TRACKS as $key => $label) {
            $levels = [];
            foreach (AssessmentQuestion::LEVELS as $level) {
                $levels[$level] = (int) ($counts->first(fn ($row) => $row->track === $key && $row->level === $level)?->total ?? 0);
            }
            $result[] = [
                'key' => $key,
                'label' => $label,
                'field' => in_array($key, AssessmentQuestion::BUSINESS_TRACKS, true) ? 'business' : 'it',
                'counts' => $levels,
                'ready' => min($levels) >= self::MIN_PER_LEVEL,
                'question_count' => array_sum(array_map(fn (int $n) => min($n, self::PER_LEVEL), $levels)),
            ];
        }

        return $result;
    }

    /**
     * Up to PER_LEVEL random published questions per level, easiest first, without the answers.
     *
     * @return list<array<string, mixed>>
     */
    public function questions(string $track): array
    {
        $this->ensureReady($track);

        $picked = [];
        foreach (AssessmentQuestion::LEVELS as $level) {
            $rows = AssessmentQuestion::query()
                ->with('options')
                ->where('track', $track)
                ->where('level', $level)
                ->where('status', AssessmentQuestion::STATUS_PUBLISHED)
                ->inRandomOrder()
                ->limit(self::PER_LEVEL)
                ->get();
            foreach ($rows as $question) {
                $picked[] = [
                    'id' => $question->id,
                    'skill' => $question->skill,
                    'level' => $question->level,
                    'prompt' => $question->prompt,
                    // Authors usually write the right answer first; shuffle so position gives nothing away.
                    'options' => $question->options->shuffle()->map(fn ($option) => ['id' => $option->id, 'body' => $option->body])->values()->all(),
                ];
            }
        }

        return $picked;
    }

    /**
     * Grade the answers, store the attempt and return it.
     *
     * @param  list<array{question_id: string, option_id?: string|null}>  $answers
     */
    public function grade(User $user, string $track, array $answers): AssessmentAttempt
    {
        // PostgreSQL returns UUIDs lower-case; an upper-case id from the client would miss the lookups below.
        $chosen = collect($answers)->mapWithKeys(fn (array $answer) => [
            strtolower($answer['question_id']) => isset($answer['option_id']) ? strtolower($answer['option_id']) : null,
        ]);
        $questions = AssessmentQuestion::query()
            ->with('options')
            ->whereIn('id', $chosen->keys())
            ->where('track', $track)
            ->where('status', AssessmentQuestion::STATUS_PUBLISHED)
            ->get()
            ->keyBy('id');

        if ($questions->count() !== $chosen->count()) {
            throw ValidationException::withMessages(['answers' => 'Bài làm có câu hỏi không còn trong bài kiểm tra. Hãy làm lại bài mới.']);
        }

        // The issued set is not stored, so require as many answers per level as questions() hands out:
        // otherwise a client could drop the hard questions and still be placed high.
        $published = $this->publishedCounts($track);
        foreach (AssessmentQuestion::LEVELS as $level) {
            if ($questions->where('level', $level)->count() !== min($published[$level], self::PER_LEVEL)) {
                throw ValidationException::withMessages(['answers' => 'Bài làm thiếu câu hỏi hoặc bài kiểm tra vừa thay đổi. Hãy làm lại bài mới.']);
            }
        }

        // questions() refuses tracks below the threshold; grading must not accept them either.
        $this->ensureReady($track);

        foreach ($questions as $question) {
            $optionId = $chosen[$question->id];
            if ($optionId !== null && ! $question->options->contains('id', $optionId)) {
                throw ValidationException::withMessages(['answers' => 'Một câu hỏi vừa được sửa trong lúc bạn làm bài. Hãy làm lại bài mới.']);
            }
        }

        $review = [];
        foreach (AssessmentQuestion::LEVELS as $level) {
            foreach ($questions->where('level', $level) as $question) {
                $optionId = $chosen[$question->id];
                $correct = $question->options->firstWhere('is_correct', true);
                $review[] = [
                    'question_id' => $question->id,
                    'skill' => $question->skill,
                    'level' => $question->level,
                    'prompt' => $question->prompt,
                    'explanation' => $question->explanation,
                    'chosen_option_id' => $optionId,
                    'correct_option_id' => $correct?->id,
                    'is_correct' => $optionId !== null && $correct !== null && $optionId === $correct->id,
                    'options' => $question->options->map(fn ($option) => ['id' => $option->id, 'body' => $option->body])->values()->all(),
                ];
            }
        }

        $perLevel = [];
        foreach (AssessmentQuestion::LEVELS as $level) {
            $rows = array_values(array_filter($review, fn (array $row) => $row['level'] === $level));
            $right = count(array_filter($rows, fn (array $row) => $row['is_correct']));
            $perLevel[$level] = ['correct' => $right, 'total' => count($rows), 'passed' => $rows !== [] && $right / count($rows) >= self::PASS_RATE];
        }

        $placed = 'beginner';
        if ($perLevel['beginner']['passed']) {
            $placed = 'intermediate';
            if ($perLevel['intermediate']['passed']) {
                $placed = 'advanced';
            }
        }

        $perSkill = collect($review)
            ->groupBy(fn (array $row) => $row['level'].'|'.$row['skill'])
            ->map(fn (Collection $rows) => [
                'skill' => $rows->first()['skill'],
                'level' => $rows->first()['level'],
                'correct' => $rows->where('is_correct', true)->count(),
                'total' => $rows->count(),
            ])
            ->sortBy(fn (array $row) => [$row['correct'] / max(1, $row['total']), array_search($row['level'], AssessmentQuestion::LEVELS, true)])
            ->values()
            ->all();

        $correctCount = count(array_filter($review, fn (array $row) => $row['is_correct']));
        $total = count($review);

        return AssessmentAttempt::query()->create([
            'user_id' => $user->id,
            'track' => $track,
            'level' => $placed,
            'score' => (int) round($correctCount * 100 / max(1, $total)),
            'correct_count' => $correctCount,
            'question_count' => $total,
            'results' => [
                'per_level' => $perLevel,
                'per_skill' => $perSkill,
                'all_levels_passed' => $perLevel['advanced']['passed'] && $placed === 'advanced',
                'recommended_template' => $track.'-'.self::TEMPLATE_LEVEL[$placed],
                'pass_rate' => self::PASS_RATE,
                'review' => $review,
            ],
        ]);
    }

    /** @return Collection<int, AssessmentAttempt> */
    public function history(User $user): Collection
    {
        return AssessmentAttempt::query()
            ->where('user_id', $user->id)
            ->latest()
            ->orderBy('id')
            ->limit(20)
            ->get(['id', 'track', 'level', 'score', 'correct_count', 'question_count', 'created_at']);
    }

    /** @return array<string, int> published questions per level for one track */
    private function publishedCounts(string $track): array
    {
        $counts = AssessmentQuestion::query()
            ->where('track', $track)
            ->where('status', AssessmentQuestion::STATUS_PUBLISHED)
            ->selectRaw('level, count(*) as total')
            ->groupBy('level')
            ->pluck('total', 'level');

        return collect(AssessmentQuestion::LEVELS)->mapWithKeys(fn (string $level) => [$level => (int) ($counts[$level] ?? 0)])->all();
    }

    private function ensureReady(string $track): void
    {
        $info = collect($this->tracks())->firstWhere('key', $track);
        if ($info === null || ! $info['ready']) {
            throw ValidationException::withMessages(['track' => 'Hướng nghề này chưa đủ câu hỏi để kiểm tra.']);
        }
    }
}
