<?php

namespace Tests\Feature\AI;

use App\Services\AI\AgentCourseDraftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Content\ContentTestHelper;
use Tests\TestCase;

class AgentCourseDraftTest extends TestCase
{
    use RefreshDatabase, ContentTestHelper;

    public function test_optional_notes_can_be_empty_when_creating_and_updating_a_draft(): void
    {
        config(['services.ai.agent_courses_enabled' => true]);
        Queue::fake();
        Sanctum::actingAs($this->createUserWithRole('contributor'));
        $id = $this->postJson('/api/ai/agents/courses/drafts', [
            'topic' => 'PHP', 'goal' => 'Build a project', 'level' => 'beginner', 'language' => 'vi',
            'playlist_id' => 'PLabcdefghijk', 'playlist_title' => 'PHP', 'notes' => '',
        ])->assertAccepted()->assertJsonPath('data.notes', '')->json('data.id');
        DB::table('agent_course_drafts')->where('id', $id)->update(['status' => 'needs_input', 'notes' => 'Earlier notes']);
        $this->patchJson("/api/ai/agents/courses/drafts/{$id}", ['notes' => ''])
            ->assertOk()->assertJsonPath('data.notes', '');
    }

    public function test_discovery_uses_learning_criteria_and_authorization(): void
    {
        config(['services.ai.url' => 'https://ai.example', 'services.ai.token' => 'test-token',
            'services.ai.agent_courses_enabled' => true]);
        $payload = ['topic' => 'PHP', 'goal' => 'Build a project', 'level' => 'beginner', 'language' => 'vi'];
        $this->postJson('/api/ai/agents/courses/discover', $payload)->assertUnauthorized();
        Sanctum::actingAs($this->createUserWithRole('user'));
        $this->postJson('/api/ai/agents/courses/discover', $payload)->assertForbidden();
        Http::fake(['ai.example/v1/agents/course/discover' => Http::response(['playlists' => []])]);
        Sanctum::actingAs($this->createUserWithRole('contributor'));
        $this->postJson('/api/ai/agents/courses/discover', $payload)->assertOk()->assertJsonPath('data.playlists', []);
        Http::assertSent(fn (Request $request) => $request['goal'] === 'Build a project'
            && $request['level'] === 'beginner' && $request['language'] === 'vi');
    }

    public function test_only_contributors_can_create_and_only_owner_can_resume_a_draft(): void
    {
        config(['services.ai.agent_courses_enabled' => true]);
        Queue::fake();
        $payload = ['topic' => 'PHP', 'goal' => 'Build a project', 'level' => 'beginner',
            'language' => 'vi', 'playlist_id' => 'PLabcdefghijk', 'playlist_title' => 'PHP'];
        $this->postJson('/api/ai/agents/courses/drafts', $payload)->assertUnauthorized();
        Sanctum::actingAs($this->createUserWithRole('user'));
        $this->postJson('/api/ai/agents/courses/drafts', $payload)->assertForbidden();
        $owner = $this->createUserWithRole('contributor');
        Sanctum::actingAs($owner);
        $id = $this->postJson('/api/ai/agents/courses/drafts', $payload)->assertAccepted()->json('data.id');
        Sanctum::actingAs($this->createUserWithRole('contributor'));
        $this->getJson("/api/ai/agents/courses/drafts/{$id}")->assertNotFound();
        $this->patchJson("/api/ai/agents/courses/drafts/{$id}", ['title' => 'Hijacked'])->assertNotFound();
        $this->postJson("/api/ai/agents/courses/drafts/{$id}/publish")->assertNotFound();
    }

    public function test_sparse_metadata_requires_creator_notes_before_publishing(): void
    {
        config(['services.ai.url' => 'https://ai.example', 'services.ai.token' => 'test-token',
            'services.ai.agent_courses_enabled' => true]);
        Queue::fake();
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/page')) {
                return Http::response(['videos' => [['video_id' => '00000000001', 'title' => 'Lesson',
                    'description' => '', 'available' => true]], 'next_page_token' => null]);
            }
            return Http::response(['summary' => '', 'sufficient_evidence' => false]);
        });
        $author = $this->createUserWithRole('contributor');
        Sanctum::actingAs($author);
        $id = $this->postJson('/api/ai/agents/courses/drafts', [
            'topic' => 'PHP', 'goal' => 'Build a project', 'level' => 'beginner', 'language' => 'vi',
            'playlist_id' => 'PLabcdefghijk', 'playlist_title' => 'PHP',
        ])->assertAccepted()->json('data.id');
        $service = app(AgentCourseDraftService::class);
        $service->process($id);
        $service->process($id);
        $this->getJson("/api/ai/agents/courses/drafts/{$id}")
            ->assertJsonPath('data.status', 'needs_input');
        $this->postJson("/api/ai/agents/courses/drafts/{$id}/publish")->assertStatus(409);
        $this->patchJson("/api/ai/agents/courses/drafts/{$id}", [
            'notes' => 'This course teaches PHP functions, arrays, and building a small web project.',
        ])->assertOk()->assertJsonPath('data.status', 'queued');
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_long_playlist_is_scanned_in_full_and_only_published_after_review(): void
    {
        config(['services.ai.url' => 'https://ai.example', 'services.ai.token' => 'test-token',
            'services.ai.agent_courses_enabled' => true]);
        Queue::fake();
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with($path, '/page')) {
                $start = match ($request['page_token']) { 'p2' => 51, 'p3' => 101, default => 1 };
                $end = min($start + 49, 120);
                $videos = [];
                for ($n = $start; $n <= $end; $n++) {
                    $videos[] = ['video_id' => sprintf('%011d', $n), 'title' => "PHP lesson {$n}",
                        'description' => 'Learn functions and web programming.', 'available' => $n !== 120];
                }
                return Http::response(['videos' => $videos, 'next_page_token' => match ($start) {
                    1 => 'p2', 51 => 'p3', default => null,
                }]);
            }
            if (str_ends_with($path, '/summarize-batch')) {
                return Http::response(['summary' => 'Functions, arrays, web programming and PHP projects.', 'sufficient_evidence' => true]);
            }
            if (str_ends_with($path, '/finalize')) {
                return Http::response(['title' => 'Practical PHP course', 'summary' => 'Learn PHP functions and build a web project.',
                    'sufficient_evidence' => true, 'questions' => $this->questions()]);
            }
            return Http::response([], 500);
        });

        $author = $this->createUserWithRole('contributor');
        Sanctum::actingAs($author);
        $response = $this->postJson('/api/ai/agents/courses/drafts', [
            'topic' => 'PHP', 'goal' => 'Build a web project', 'level' => 'beginner', 'language' => 'vi',
            'playlist_id' => 'PLabcdefghijk', 'playlist_title' => 'PHP playlist',
        ])->assertAccepted();
        $id = $response->json('data.id');
        $service = app(AgentCourseDraftService::class);
        for ($n = 0; $n < 12; $n++) {
            $service->process($id);
            if ($service->show($author, $id)['status'] === 'ready') break;
        }
        $ready = $service->show($author, $id);
        $this->assertSame('ready', $ready['status']);
        $this->assertSame(120, $ready['scanned_count']);
        $this->assertSame(119, $ready['selected_count']);
        $this->assertSame(1, $ready['issue_count']);
        $this->assertDatabaseCount('articles', 0);
        $this->postJson("/api/ai/agents/courses/drafts/{$id}/publish")->assertStatus(409);

        $this->patchJson("/api/ai/agents/courses/drafts/{$id}", ['excluded_video_ids' => [sprintf('%011d', 120)]])->assertOk();
        for ($n = 0; $n < 10; $n++) {
            $service->process($id);
            if ($service->show($author, $id)['status'] === 'ready') break;
        }
        $published = $this->postJson("/api/ai/agents/courses/drafts/{$id}/publish")
            ->assertCreated()->assertJsonPath('data.status', 'published');
        $articleId = $published->json('data.id');
        $this->assertSame(119, DB::table('course_video_items')->where('article_id', $articleId)->count());
        $this->getJson("/api/v1/articles/{$articleId}/videos?page=3")
            ->assertOk()->assertJsonPath('data.total', 119)->assertJsonCount(19, 'data.videos');
        $this->assertDatabaseHas('course_quizzes', ['article_id' => $articleId]);
    }

    private function questions(): array
    {
        return array_map(fn ($n) => ['prompt' => "What does PHP concept {$n} do?",
            'options' => ['Correct', 'Wrong A', 'Wrong B', 'Wrong C'],
            'correct_index' => 0, 'explanation' => 'The first answer is correct.'], range(1, 5));
    }
}
