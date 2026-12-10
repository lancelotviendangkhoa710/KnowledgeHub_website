<?php

namespace Tests\Feature\Content;

use Tests\TestCase;

/** CAR-01: career orientation quiz (stateless, public). */
class CareerOrientationTest extends TestCase
{
    public function test_meta_lists_majors_and_counts(): void
    {
        $this->getJson('/api/v1/career/meta')
            ->assertOk()
            ->assertJsonPath('data.majors.0.key', 'httt')
            ->assertJsonPath('data.career_count', 27)
            ->assertJsonPath('data.question_count', 23)
            ->assertJsonPath('data.max_questions', 16)
            ->assertJsonMissingPath('data.majors.0.boost');
    }

    public function test_first_step_returns_a_question_without_scores(): void
    {
        $response = $this->postJson('/api/v1/career/step', ['major' => 'httt', 'answers' => []])
            ->assertOk()
            ->assertJsonPath('data.done', false)
            ->assertJsonPath('data.answered', 0)
            ->assertJsonPath('data.question.options.0.index', 0);
        $this->assertNotEmpty($response->json('data.question.prompt'));
        $this->assertStringNotContainsString('scores', $response->getContent());
    }

    public function test_input_is_validated(): void
    {
        $this->postJson('/api/v1/career/step', ['major' => 'chef', 'answers' => []])->assertUnprocessable()->assertJsonValidationErrors('major');
        $this->postJson('/api/v1/career/step', ['major' => 'httt', 'answers' => [['question_id' => 'nope', 'option' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.0.question_id');
        $this->postJson('/api/v1/career/step', ['major' => 'httt', 'answers' => [['question_id' => 'q1', 'option' => 7]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.0.option');
        $this->postJson('/api/v1/career/step', ['major' => 'httt', 'answers' => [['question_id' => 'q1', 'option' => 0], ['question_id' => 'q1', 'option' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers.0.question_id');
    }

    public function test_two_unsure_answers_bring_an_easy_question(): void
    {
        $answers = [];
        foreach ([null, null] as $option) {
            $step = $this->postJson('/api/v1/career/step', ['major' => 'none', 'answers' => $answers])->json('data');
            $answers[] = ['question_id' => $step['question']['id'], 'option' => $option];
        }

        $this->postJson('/api/v1/career/step', ['major' => 'none', 'answers' => $answers])
            ->assertOk()
            ->assertJsonPath('data.question.group', 'Câu tình huống dễ');
    }

    public function test_choosing_finance_answers_ends_with_finance_on_top(): void
    {
        $result = $this->play('tcnh', ['fin', 'aud', 'bank']);

        $this->assertTrue($result['done']);
        $this->assertLessThanOrEqual(16, $result['answered']);
        $this->assertSame('fin', $result['result']['careers'][0]['key']);
        $this->assertCount(3, $result['result']['careers']);
        $this->assertTrue($result['result']['major_matches']);
        $this->assertNotEmpty($result['result']['reasons']);
    }

    public function test_choosing_data_answers_points_to_the_placement_test(): void
    {
        $result = $this->play('httt', ['de']);

        $this->assertSame('de', $result['result']['careers'][0]['key']);
        $this->assertSame('data-engineer', $result['result']['careers'][0]['placement_track']);
    }

    /**
     * Answer each question with the option that gives the most points to the wanted careers.
     *
     * @param  list<string>  $want
     * @return array<string, mixed>
     */
    private function play(string $major, array $want): array
    {
        $bank = array_column(json_decode(file_get_contents(resource_path('data/career-orientation.json')), true)['questions'], null, 'id');
        $answers = [];
        for ($i = 0; $i < 20; $i++) {
            $step = $this->postJson('/api/v1/career/step', ['major' => $major, 'answers' => $answers])->assertOk()->json('data');
            if ($step['done']) {
                return $step;
            }
            $best = 0;
            $bestScore = PHP_INT_MIN;
            foreach ($bank[$step['question']['id']]['options'] as $index => $option) {
                $score = array_sum(array_map(fn (string $k) => $option['scores'][$k] ?? 0, $want));
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $index;
                }
            }
            $answers[] = ['question_id' => $step['question']['id'], 'option' => $best];
        }
        $this->fail('The quiz did not finish.');
    }
}
