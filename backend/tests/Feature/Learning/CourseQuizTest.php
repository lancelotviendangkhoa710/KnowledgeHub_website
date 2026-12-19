<?php

namespace Tests\Feature\Learning;

use App\Services\Content\ArticleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Content\ContentTestHelper;
use Tests\TestCase;

class CourseQuizTest extends TestCase
{
    use RefreshDatabase, ContentTestHelper;

    public function test_quiz_requires_strictly_more_than_seventy_percent_and_keeps_a_prior_pass(): void
    {
        $author = $this->createUserWithRole('contributor');
        $student = $this->createUserWithRole('user');
        $article = app(ArticleService::class)->create(['title' => 'PHP course', 'content' => 'Learn PHP'], $author);
        $article = app(ArticleService::class)->publish($article);
        Sanctum::actingAs($author);
        $this->postJson("/api/v1/articles/{$article->id}/quiz", ['questions' => $this->questions()])->assertCreated();
        $this->postJson("/api/v1/articles/{$article->id}/quiz/publish")->assertOk();

        Sanctum::actingAs($student);
        $this->putJson("/api/learning/articles/{$article->id}/completion")->assertStatus(409);
        $quiz = $this->getJson("/api/v1/articles/{$article->id}/quiz")->assertOk()->json('data');
        $this->assertArrayNotHasKey('is_correct', $quiz['questions'][0]['options'][0]);
        $this->assertArrayNotHasKey('explanation', $quiz['questions'][0]);
        $wrong = $this->answers($quiz, 7);
        $this->postJson("/api/learning/articles/{$article->id}/quiz/attempts", ['answers' => $wrong])
            ->assertCreated()->assertJsonPath('data.correct_count', 7)->assertJsonPath('data.passed', false);
        $this->putJson("/api/learning/articles/{$article->id}/completion")->assertStatus(409);

        $pass = $this->answers($quiz, 8);
        $this->postJson("/api/learning/articles/{$article->id}/quiz/attempts", ['answers' => $pass])
            ->assertCreated()->assertJsonPath('data.passed', true);
        $this->postJson("/api/learning/articles/{$article->id}/quiz/attempts", ['answers' => $wrong])
            ->assertCreated()->assertJsonPath('data.passed', false)->assertJsonPath('data.ever_passed', true);
        $this->putJson("/api/learning/articles/{$article->id}/completion")->assertOk();
        $this->assertDatabaseHas('article_completions', ['user_id' => $student->id, 'article_id' => $article->id]);

        Sanctum::actingAs($author);
        $this->postJson("/api/v1/articles/{$article->id}/quiz", ['questions' => $this->questions('Revised')])->assertCreated();
        $this->postJson("/api/v1/articles/{$article->id}/quiz/publish")->assertOk();
        Sanctum::actingAs($student);
        $this->getJson("/api/v1/articles/{$article->id}/quiz")->assertJsonPath('data.passed', true);
        $this->assertSame(2, DB::table('course_quiz_versions')->count());
        $this->assertSame(3, DB::table('course_quiz_attempts')->count());
    }

    public function test_quiz_editing_is_owner_only_and_legacy_course_is_unaffected(): void
    {
        $author = $this->createUserWithRole('contributor');
        $other = $this->createUserWithRole('contributor');
        $student = $this->createUserWithRole('user');
        $article = app(ArticleService::class)->create(['title' => 'Legacy course', 'content' => 'Body'], $author);
        $article = app(ArticleService::class)->publish($article);

        Sanctum::actingAs($other);
        $this->postJson("/api/v1/articles/{$article->id}/quiz", ['questions' => $this->questions()])->assertForbidden();
        Sanctum::actingAs($student);
        $this->getJson("/api/v1/articles/{$article->id}/quiz")->assertJsonPath('data', null);
        $this->putJson("/api/learning/articles/{$article->id}/completion")->assertOk();
    }

    public function test_prior_course_completion_is_preserved_and_answers_are_private_until_submission(): void
    {
        $author = $this->createUserWithRole('contributor');
        $student = $this->createUserWithRole('user');
        $article = app(ArticleService::class)->create(['title' => 'Old PHP course', 'content' => 'Body'], $author);
        $article = app(ArticleService::class)->publish($article);
        Sanctum::actingAs($student);
        $this->putJson("/api/learning/articles/{$article->id}/completion")->assertOk();

        Sanctum::actingAs($author);
        $this->postJson("/api/v1/articles/{$article->id}/quiz", ['questions' => $this->questions()])->assertCreated();
        $this->postJson("/api/v1/articles/{$article->id}/quiz/publish")->assertOk();
        $this->assertDatabaseHas('article_completions', ['user_id' => $student->id, 'article_id' => $article->id]);
        Sanctum::actingAs($student);
        $this->putJson("/api/learning/articles/{$article->id}/completion")->assertOk();
        $quiz = $this->getJson("/api/v1/articles/{$article->id}/quiz")->assertOk()->json('data');
        $this->assertArrayNotHasKey('is_correct', $quiz['questions'][0]['options'][0]);
        $this->postJson("/api/learning/articles/{$article->id}/quiz/attempts", [
            'answers' => array_fill_keys(array_column($quiz['questions'], 'id'), '00000000-0000-4000-8000-000000000001'),
        ])->assertUnprocessable();
        $this->assertDatabaseCount('course_quiz_attempts', 0);
    }

    private function questions(string $prefix = 'Question'): array
    {
        return array_map(fn ($index) => [
            'prompt' => "{$prefix} {$index}: Which statement is correct?",
            'options' => ['Correct answer', 'Wrong one', 'Wrong two', 'Wrong three'],
            'correct_index' => 0, 'explanation' => 'The first option is correct.',
        ], range(1, 10));
    }

    private function answers(array $quiz, int $correct): array
    {
        $answers = [];
        foreach ($quiz['questions'] as $index => $question) {
            $answers[$question['id']] = $question['options'][$index < $correct ? 0 : 1]['id'];
        }
        return $answers;
    }
}
