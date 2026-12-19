<?php

namespace Tests\Feature\Content;

use App\Models\AssessmentQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ASM-02: placement test for newcomers. */
class PlacementTestTest extends TestCase
{
    use ContentTestHelper;
    use RefreshDatabase;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->author = $this->createUserWithRole('contributor');
    }

    public function test_tracks_are_public_and_report_readiness(): void
    {
        $this->seedTrack('data-engineer', 2);
        $this->question('software-engineer', 'beginner', 'published');
        $this->question('data-engineer', 'advanced', 'draft');

        $this->getJson('/api/v1/assessment/tracks')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'data-engineer')
            ->assertJsonPath('data.0.counts.advanced', 2)
            ->assertJsonPath('data.0.ready', true)
            ->assertJsonPath('data.0.question_count', 6)
            ->assertJsonPath('data.1.ready', false)
            ->assertJsonPath('meta.pass_rate', 0.6);
    }

    public function test_tracks_cover_every_career_link_and_carry_a_field(): void
    {
        $data = json_decode((string) file_get_contents(resource_path('data/career-orientation.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($data['careers'] as $career) {
            if ($career['placement_track'] !== null) {
                $this->assertArrayHasKey($career['placement_track'], AssessmentQuestion::TRACKS, $career['key']);
            }
        }
        $this->assertEmpty(array_diff(AssessmentQuestion::BUSINESS_TRACKS, array_keys(AssessmentQuestion::TRACKS)));

        $tracks = collect($this->getJson('/api/v1/assessment/tracks')->assertOk()->json('data'))->keyBy('key');
        $this->assertCount(count(AssessmentQuestion::TRACKS), $tracks);
        $this->assertSame('it', $tracks['data-analyst']['field']);
        $this->assertSame('business', $tracks['business-analyst']['field']);
        $this->assertFalse($tracks['business-analyst']['ready']);
    }

    public function test_questions_need_login_a_ready_track_and_hide_answers(): void
    {
        $this->seedTrack('data-engineer', 5);
        $this->getJson('/api/v1/assessment/tracks/data-engineer/questions')->assertUnauthorized();

        Sanctum::actingAs($this->createUserWithRole('user'));
        $this->getJson('/api/v1/assessment/tracks/software-engineer/questions')->assertUnprocessable()->assertJsonValidationErrors('track');
        $this->getJson('/api/v1/assessment/tracks/chef/questions')->assertNotFound();

        $response = $this->getJson('/api/v1/assessment/tracks/data-engineer/questions')->assertOk()->assertJsonCount(12, 'data');
        $this->assertSame(['beginner', 'intermediate', 'advanced'], array_values(array_unique($response->json('data.*.level'))));
        $this->assertStringNotContainsString('is_correct', $response->getContent());
    }

    public function test_placement_follows_the_first_level_not_passed(): void
    {
        $ids = $this->seedTrack('data-engineer', 2);
        $user = $this->createUserWithRole('user');
        Sanctum::actingAs($user);

        $this->submit($ids, [])->assertCreated()
            ->assertJsonPath('data.level', 'beginner')
            ->assertJsonPath('data.score', 0)
            ->assertJsonPath('data.results.recommended_template', 'data-engineer-foundation');

        $this->submit($ids, ['beginner'])->assertCreated()
            ->assertJsonPath('data.level', 'intermediate')
            ->assertJsonPath('data.correct_count', 2)
            ->assertJsonPath('data.question_count', 6)
            ->assertJsonPath('data.results.per_level.beginner.passed', true)
            ->assertJsonPath('data.results.recommended_template', 'data-engineer-intermediate');

        $this->submit($ids, ['beginner', 'intermediate', 'advanced'])->assertCreated()
            ->assertJsonPath('data.level', 'advanced')
            ->assertJsonPath('data.score', 100)
            ->assertJsonPath('data.results.all_levels_passed', true)
            ->assertJsonPath('data.results.recommended_template', 'data-engineer-senior')
            ->assertJsonPath('data.results.review.0.is_correct', true);

        // Passing intermediate without beginner still starts at beginner.
        $this->submit($ids, ['intermediate', 'advanced'])->assertCreated()->assertJsonPath('data.level', 'beginner');

        $this->getJson('/api/v1/assessment/attempts')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_answers_must_belong_to_the_published_track(): void
    {
        $ids = $this->seedTrack('data-engineer', 2);
        $draft = $this->question('data-engineer', 'beginner', 'draft');
        Sanctum::actingAs($this->createUserWithRole('user'));

        $this->postJson('/api/v1/assessment/attempts', ['track' => 'software-engineer', 'answers' => [['question_id' => $ids['beginner'][0]['id'], 'option_id' => null]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');
        $this->postJson('/api/v1/assessment/attempts', ['track' => 'data-engineer', 'answers' => [['question_id' => $draft['id'], 'option_id' => null]]])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');
        $this->postJson('/api/v1/assessment/attempts', ['track' => 'data-engineer', 'answers' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');
    }

    public function test_a_track_below_the_threshold_cannot_be_graded(): void
    {
        $only = $this->question('software-engineer', 'beginner', 'published');
        Sanctum::actingAs($this->createUserWithRole('user'));

        $this->postJson('/api/v1/assessment/attempts', ['track' => 'software-engineer', 'answers' => [['question_id' => $only['id'], 'option_id' => $only['correct']]]])
            ->assertUnprocessable()->assertJsonValidationErrors('track');
        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_every_issued_level_must_be_answered(): void
    {
        $ids = $this->seedTrack('data-engineer', 2);
        Sanctum::actingAs($this->createUserWithRole('user'));

        $onlyEasy = [['question_id' => $ids['beginner'][0]['id'], 'option_id' => $ids['beginner'][0]['correct']]];
        $this->postJson('/api/v1/assessment/attempts', ['track' => 'data-engineer', 'answers' => $onlyEasy])
            ->assertUnprocessable()->assertJsonValidationErrors('answers');

        unset($ids['advanced']);
        $this->submit($ids, ['beginner', 'intermediate'])->assertUnprocessable()->assertJsonValidationErrors('answers');
        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_upper_case_ids_are_graded(): void
    {
        $ids = $this->seedTrack('data-engineer', 2);
        Sanctum::actingAs($this->createUserWithRole('user'));

        $answers = [];
        foreach ($ids as $questions) {
            foreach ($questions as $question) {
                $answers[] = ['question_id' => strtoupper($question['id']), 'option_id' => strtoupper($question['correct'])];
            }
        }

        $this->postJson('/api/v1/assessment/attempts', ['track' => 'data-engineer', 'answers' => $answers])
            ->assertCreated()->assertJsonPath('data.score', 100);
    }

    public function test_an_option_replaced_during_the_test_is_rejected(): void
    {
        $ids = $this->seedTrack('data-engineer', 2);
        Sanctum::actingAs($this->createUserWithRole('user'));

        $stale = $ids['beginner'][0]['correct'];
        DB::table('assessment_options')->where('id', $stale)->update(['id' => (string) Str::uuid()]);

        $this->submit($ids, ['beginner'])->assertUnprocessable()->assertJsonValidationErrors('answers');
        $this->assertDatabaseCount('assessment_attempts', 0);
    }

    public function test_attempts_are_private(): void
    {
        $ids = $this->seedTrack('data-engineer', 2);
        Sanctum::actingAs($this->createUserWithRole('user'));
        $attemptId = $this->submit($ids, ['beginner'])->json('data.id');

        Sanctum::actingAs($this->createUserWithRole('user'));
        $this->getJson("/api/v1/assessment/attempts/{$attemptId}")->assertNotFound();
        $this->getJson('/api/v1/assessment/attempts')->assertOk()->assertJsonCount(0, 'data');
    }

    /** @param  array<string, list<array{id: string, correct: string, wrong: string}>>  $ids  @param  list<string>  $rightLevels */
    private function submit(array $ids, array $rightLevels)
    {
        $answers = [];
        foreach ($ids as $level => $questions) {
            foreach ($questions as $question) {
                $answers[] = ['question_id' => $question['id'], 'option_id' => in_array($level, $rightLevels, true) ? $question['correct'] : $question['wrong']];
            }
        }

        return $this->postJson('/api/v1/assessment/attempts', ['track' => 'data-engineer', 'answers' => $answers]);
    }

    /** @return array<string, list<array{id: string, correct: string, wrong: string}>> */
    private function seedTrack(string $track, int $perLevel): array
    {
        $ids = [];
        foreach (AssessmentQuestion::LEVELS as $level) {
            for ($i = 0; $i < $perLevel; $i++) {
                $ids[$level][] = $this->question($track, $level, 'published');
            }
        }

        return $ids;
    }

    /** @return array{id: string, correct: string, wrong: string} */
    private function question(string $track, string $level, string $status): array
    {
        $id = (string) Str::uuid();
        DB::table('assessment_questions')->insert([
            'id' => $id, 'author_id' => $this->author->id, 'track' => $track, 'skill' => 'Skill '.$level, 'level' => $level,
            'prompt' => 'Question '.Str::random(6), 'explanation' => 'Why', 'status' => $status,
            'published_at' => $status === 'published' ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $correct = (string) Str::uuid();
        $wrong = (string) Str::uuid();
        DB::table('assessment_options')->insert([
            ['id' => $correct, 'question_id' => $id, 'position' => 1, 'body' => 'Right', 'is_correct' => true],
            ['id' => $wrong, 'question_id' => $id, 'position' => 2, 'body' => 'Wrong', 'is_correct' => false],
        ]);

        return ['id' => $id, 'correct' => $correct, 'wrong' => $wrong];
    }
}
