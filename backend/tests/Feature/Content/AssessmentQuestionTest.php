<?php

namespace Tests\Feature\Content;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ASM-01: placement-test question bank managed in Studio. */
class AssessmentQuestionTest extends TestCase
{
    use ContentTestHelper;
    use RefreshDatabase;

    public function test_guest_and_plain_user_cannot_manage_questions(): void
    {
        $this->getJson('/api/v1/assessment/questions')->assertUnauthorized();
        $this->postJson('/api/v1/assessment/questions', $this->payload())->assertUnauthorized();

        Sanctum::actingAs($this->createUserWithRole('user'));
        $this->getJson('/api/v1/assessment/questions')->assertForbidden();
        $this->postJson('/api/v1/assessment/questions', $this->payload())->assertForbidden();
    }

    public function test_contributor_creates_a_draft_with_ordered_options(): void
    {
        Sanctum::actingAs($this->createUserWithRole('contributor'));

        $response = $this->postJson('/api/v1/assessment/questions', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.track', 'data-engineer')
            ->assertJsonPath('data.options.0.position', 1)
            ->assertJsonPath('data.options.0.is_correct', true)
            ->assertJsonCount(3, 'data.options');
        $this->assertNull($response->json('data.published_at'));
    }

    public function test_exactly_one_correct_unique_option_is_required(): void
    {
        Sanctum::actingAs($this->createUserWithRole('contributor'));

        $none = $this->payload(['options' => [['body' => 'A', 'is_correct' => false], ['body' => 'B', 'is_correct' => false]]]);
        $this->postJson('/api/v1/assessment/questions', $none)->assertUnprocessable()->assertJsonValidationErrors('options');

        $two = $this->payload(['options' => [['body' => 'A', 'is_correct' => true], ['body' => 'B', 'is_correct' => true]]]);
        $this->postJson('/api/v1/assessment/questions', $two)->assertUnprocessable()->assertJsonValidationErrors('options');

        $same = $this->payload(['options' => [['body' => 'A', 'is_correct' => true], ['body' => ' a ', 'is_correct' => false]]]);
        $this->postJson('/api/v1/assessment/questions', $same)->assertUnprocessable()->assertJsonValidationErrors('options');

        $this->postJson('/api/v1/assessment/questions', $this->payload(['track' => 'chef', 'level' => 'expert']))
            ->assertUnprocessable()->assertJsonValidationErrors(['track', 'level']);

        $arrayBody = $this->payload(['options' => [['body' => ['A'], 'is_correct' => true], ['body' => 'B', 'is_correct' => false]]]);
        $this->postJson('/api/v1/assessment/questions', $arrayBody)->assertUnprocessable()->assertJsonValidationErrors('options.0.body');
    }

    public function test_contributor_only_sees_and_changes_own_questions_admin_sees_all(): void
    {
        $owner = $this->createUserWithRole('contributor');
        $other = $this->createUserWithRole('contributor');
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/v1/assessment/questions', $this->payload())->json('data.id');

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/assessment/questions')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/assessment/questions/{$id}")->assertNotFound();
        $this->putJson("/api/v1/assessment/questions/{$id}", $this->payload())->assertNotFound();
        $this->postJson("/api/v1/assessment/questions/{$id}/publish")->assertNotFound();
        $this->deleteJson("/api/v1/assessment/questions/{$id}")->assertNotFound();

        Sanctum::actingAs($this->createUserWithRole('admin'));
        $this->getJson('/api/v1/assessment/questions')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/assessment/questions/{$id}")->assertOk()->assertJsonPath('data.author.id', $owner->id);
    }

    public function test_edit_publish_archive_and_delete(): void
    {
        Sanctum::actingAs($this->createUserWithRole('contributor'));
        $id = $this->postJson('/api/v1/assessment/questions', $this->payload())->json('data.id');

        $edited = $this->payload(['prompt' => 'Câu hỏi đã sửa?', 'options' => [['body' => 'Mới A', 'is_correct' => false], ['body' => 'Mới B', 'is_correct' => true]]]);
        $this->putJson("/api/v1/assessment/questions/{$id}", $edited)
            ->assertOk()
            ->assertJsonPath('data.prompt', 'Câu hỏi đã sửa?')
            ->assertJsonCount(2, 'data.options')
            ->assertJsonPath('data.options.1.is_correct', true);
        $this->assertDatabaseCount('assessment_options', 2);

        $published = $this->postJson("/api/v1/assessment/questions/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');
        $this->assertNotNull($published->json('data.published_at'));
        $this->postJson("/api/v1/assessment/questions/{$id}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->getJson('/api/v1/assessment/questions?status=archived')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/assessment/questions?status=draft')->assertOk()->assertJsonCount(0, 'data');

        $this->deleteJson("/api/v1/assessment/questions/{$id}")->assertNoContent();
        $this->assertDatabaseCount('assessment_questions', 0);
        $this->assertDatabaseCount('assessment_options', 0);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'track' => 'data-engineer',
            'skill' => 'SQL',
            'level' => 'beginner',
            'prompt' => 'Câu lệnh nào đếm số đơn theo khách hàng?',
            'explanation' => 'GROUP BY gom nhóm.',
            'options' => [
                ['body' => 'GROUP BY customer_id', 'is_correct' => true],
                ['body' => 'ORDER BY customer_id', 'is_correct' => false],
                ['body' => 'DISTINCT customer_id', 'is_correct' => false],
            ],
        ], $override);
    }
}
