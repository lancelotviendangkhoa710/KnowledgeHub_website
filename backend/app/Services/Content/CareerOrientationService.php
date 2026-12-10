<?php

namespace App\Services\Content;

use Illuminate\Validation\ValidationException;

/**
 * CAR-01: career orientation quiz for newcomers. No AI and no database.
 *
 * The question bank, careers and majors are a fixed file (resources/data/career-orientation.json).
 * The client sends the major and every answer so far; the server adds up points per career and
 * either picks the next question or returns the result. Each answer is an option index or null
 * ("Mình chưa rõ", no points).
 *
 * Next question: the unasked one whose options separate the two leading careers the most.
 * After `unsure_run_for_easy` "not sure" answers in a row, an easy scenario question comes next.
 * Stop at `max_questions`, or from `min_questions` on when the leader is `stop_margin` points
 * (percent) ahead of the second career.
 */
class CareerOrientationService
{
    /** @var array<string, mixed>|null */
    private ?array $data = null;

    /** @return array<string, mixed> */
    public function data(): array
    {
        if ($this->data === null) {
            $path = resource_path('data/career-orientation.json');
            $this->data = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        }

        return $this->data;
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        $data = $this->data();

        return [
            'majors' => array_map(fn (array $m) => ['key' => $m['key'], 'label' => $m['label'], 'group' => $m['group']], $data['majors']),
            'career_count' => count($data['careers']),
            'it_count' => count(array_filter($data['careers'], fn (array $c) => $c['field'] === 'it')),
            'business_count' => count(array_filter($data['careers'], fn (array $c) => $c['field'] === 'business')),
            'question_count' => count($data['questions']),
            'max_questions' => $data['rules']['max_questions'],
        ];
    }

    /** @return list<string> */
    public function majorKeys(): array
    {
        return array_column($this->data()['majors'], 'key');
    }

    /**
     * @param  list<array{question_id: string, option: int|null}>  $answers
     * @return array<string, mixed>
     */
    public function step(string $major, array $answers): array
    {
        $data = $this->data();
        $rules = $data['rules'];
        $questions = array_column($data['questions'], null, 'id');

        $scores = $this->majorBoost($major);
        $picked = [];
        $unsure = 0;
        $unsureRun = 0;
        foreach ($answers as $i => $answer) {
            $question = $questions[$answer['question_id']] ?? null;
            if ($question === null) {
                throw ValidationException::withMessages(["answers.$i.question_id" => 'Câu hỏi không tồn tại.']);
            }
            $option = $answer['option'];
            if ($option === null) {
                $unsure++;
                $unsureRun++;
                continue;
            }
            $chosen = $question['options'][$option] ?? null;
            if ($chosen === null) {
                throw ValidationException::withMessages(["answers.$i.option" => 'Đáp án không hợp lệ.']);
            }
            $unsureRun = 0;
            $picked[] = $chosen;
            foreach ($chosen['scores'] as $career => $points) {
                $scores[$career] = ($scores[$career] ?? 0) + $points;
            }
        }

        $answered = count($answers);
        $asked = array_column($answers, 'question_id');
        $ranked = $this->rank($scores, $answered);
        $next = $this->nextQuestion($asked, $ranked, $unsureRun);
        $leadGap = $ranked[0]['percent'] - $ranked[1]['percent'];
        $done = $answered >= $rules['max_questions']
            || ($answered >= $rules['min_questions'] && $leadGap >= $rules['stop_margin'])
            || $next === null;

        if (! $done) {
            return [
                'done' => false,
                'answered' => $answered,
                'max_questions' => $rules['max_questions'],
                'question' => [
                    'id' => $next['id'],
                    'group' => $next['group'],
                    'prompt' => $next['prompt'],
                    'hint' => $this->hint($answered, $unsureRun, $next),
                    'options' => array_map(fn (array $o, int $i) => ['index' => $i, 'text' => $o['text']], $next['options'], array_keys($next['options'])),
                ],
            ];
        }

        return [
            'done' => true,
            'answered' => $answered,
            'unsure_count' => $unsure,
            'result' => $this->result($major, $ranked, $picked),
        ];
    }

    /** @return array<string, int> */
    private function majorBoost(string $major): array
    {
        foreach ($this->data()['majors'] as $m) {
            if ($m['key'] === $major) {
                return $m['boost'];
            }
        }

        return [];
    }

    /**
     * Percent = 50 + 50 × points / (2 × answered), kept between 5 and 97. Ties keep file order.
     *
     * @param  array<string, int>  $scores
     * @return list<array{key: string, percent: int}>
     */
    private function rank(array $scores, int $answered): array
    {
        $max = max(2, $answered * 2);
        $rows = [];
        foreach ($this->data()['careers'] as $order => $career) {
            $points = $scores[$career['key']] ?? 0;
            $rows[] = ['key' => $career['key'], 'percent' => max(5, min(97, (int) round(50 + 50 * $points / $max))), 'order' => $order];
        }
        usort($rows, fn (array $a, array $b) => [$b['percent'], $a['order']] <=> [$a['percent'], $b['order']]);

        return array_map(fn (array $r) => ['key' => $r['key'], 'percent' => $r['percent']], $rows);
    }

    /**
     * @param  list<string>  $asked
     * @param  list<array{key: string, percent: int}>  $ranked
     * @return array<string, mixed>|null
     */
    private function nextQuestion(array $asked, array $ranked, int $unsureRun): ?array
    {
        $left = array_values(array_filter($this->data()['questions'], fn (array $q) => ! in_array($q['id'], $asked, true)));
        if ($left === []) {
            return null;
        }
        if ($unsureRun >= $this->data()['rules']['unsure_run_for_easy']) {
            foreach ($left as $question) {
                if ($question['easy']) {
                    return $question;
                }
            }
        }

        [$a, $b] = [$ranked[0]['key'], $ranked[1]['key']];
        $best = null;
        $bestGap = -1;
        foreach ($left as $question) {
            if ($question['easy']) {
                continue;
            }
            $gap = 0;
            foreach ($question['options'] as $option) {
                $gap += abs(($option['scores'][$a] ?? 0) - ($option['scores'][$b] ?? 0));
            }
            if ($gap > $bestGap) {
                $bestGap = $gap;
                $best = $question;
            }
        }

        return $best ?? $left[0];
    }

    /** @param  array<string, mixed>  $question */
    private function hint(int $answered, int $unsureRun, array $question): string
    {
        if ($question['easy'] && $unsureRun >= $this->data()['rules']['unsure_run_for_easy']) {
            return 'Bạn chọn "Mình chưa rõ" 2 lần nên câu này dễ trả lời hơn.';
        }

        return $answered === 0
            ? 'Câu đầu tiên, chọn theo ngành học của bạn.'
            : 'Câu này được chọn dựa trên các câu trả lời trước của bạn.';
    }

    /**
     * @param  list<array{key: string, percent: int}>  $ranked
     * @param  list<array{text: string, scores: array<string, int>}>  $picked
     * @return array<string, mixed>
     */
    private function result(string $major, array $ranked, array $picked): array
    {
        $careers = array_column($this->data()['careers'], null, 'key');
        $top = array_map(function (array $row) use ($careers): array {
            $career = $careers[$row['key']];

            return [
                'key' => $career['key'],
                'label' => $career['label'],
                'field' => $career['field'],
                'description' => $career['description'],
                'percent' => $row['percent'],
                'placement_track' => $career['placement_track'],
            ];
        }, array_slice($ranked, 0, 3));

        $leader = $top[0]['key'];
        $reasons = [];
        foreach ($picked as $option) {
            if (($option['scores'][$leader] ?? 0) >= 2 && count($reasons) < 4) {
                $reasons[] = $option['text'];
            }
        }

        return [
            'careers' => $top,
            'reasons' => $reasons,
            'major_matches' => ($this->majorBoost($major)[$leader] ?? 0) > 0,
        ];
    }
}
