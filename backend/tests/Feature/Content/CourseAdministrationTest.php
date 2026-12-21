<?php

namespace Tests\Feature\Content;

use App\Models\Article;
use App\Services\Content\ArticleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CourseAdministrationTest extends TestCase
{
    use RefreshDatabase, ContentTestHelper;

    public function test_management_index_limits_contributors_and_reserves_trash_for_admin(): void
    {
        $owner = $this->createUserWithRole('contributor');
        $other = $this->createUserWithRole('contributor');
        $admin = $this->createUserWithRole('admin');
        $own = app(ArticleService::class)->create(['title' => 'Own draft', 'content' => 'Body'], $owner);
        $foreign = app(ArticleService::class)->create(['title' => 'Foreign draft', 'content' => 'Body'], $other);
        $deleted = app(ArticleService::class)->create(['title' => 'Deleted draft', 'content' => 'Body'], $other);
        $deleted->delete();
        $url = '/api/v1/contributor/courses';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($this->createUserWithRole('user'), 'sanctum')->getJson($url)->assertForbidden();
        $this->actingAs($owner, 'sanctum')->getJson($url)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->getJson($url.'?trashed=only')->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson($url)->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($url.'?trashed=only')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $deleted->id);
        $this->getJson($url.'?status=draft&search=Foreign')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $foreign->id);
    }

    public function test_admin_can_manage_another_contributors_course_without_changing_owner(): void
    {
        $owner = $this->createUserWithRole('contributor');
        $article = app(ArticleService::class)->create(['title' => 'Original', 'content' => 'Body'], $owner);
        $url = '/api/v1/articles/'.$article->id;
        $payload = ['title' => 'Revised', 'content' => 'Updated body'];
        $this->postJson($url.'/versions', $payload)->assertUnauthorized();
        foreach (['user', 'contributor'] as $role) {
            $this->actingAs($this->createUserWithRole($role), 'sanctum');
            $this->postJson($url.'/versions', $payload)->assertForbidden();
            $this->postJson($url.'/publish')->assertForbidden();
            $this->postJson($url.'/archive')->assertForbidden();
            $this->deleteJson($url)->assertForbidden();
        }
        $this->actingAs($owner, 'sanctum')->postJson($url.'/versions', $payload)->assertOk();
        $this->actingAs($this->createUserWithRole('admin'), 'sanctum')
            ->postJson($url.'/versions', $payload)->assertOk();
        $this->postJson($url.'/publish')->assertOk()->assertJsonPath('data.status', 'published');
        $this->postJson($url.'/archive')->assertOk()->assertJsonPath('data.status', 'archived');
        $this->assertSame($owner->id, $article->fresh()->author_id);
        $this->deleteJson($url)->assertOk();
        $this->assertSoftDeleted('articles', ['id' => $article->id]);
    }

    public function test_deleted_course_is_inaccessible_and_restore_preserves_learning_data(): void
    {
        $owner = $this->createUserWithRole('contributor');
        $student = $this->createUserWithRole('user');
        $admin = $this->createUserWithRole('admin');
        $service = app(ArticleService::class);
        $article = $service->publish($service->create(['title' => 'Published course', 'content' => 'Body'], $owner));
        $versionId = $article->published_version_id;
        $url = '/api/v1/articles/'.$article->id;
        $restore = '/api/v1/contributor/courses/'.$article->id.'/restore';
        $this->postJson($restore)->assertUnauthorized();
        $this->actingAs($student, 'sanctum');
        $this->putJson('/api/learning/articles/'.$article->id.'/enrollment')->assertOk();
        $this->putJson('/api/learning/articles/'.$article->id.'/completion')->assertOk();
        $this->postJson($url.'/bookmark')->assertCreated();
        $this->actingAs($admin, 'sanctum')->deleteJson($url)->assertOk();
        $this->actingAs($student, 'sanctum');
        foreach ([$url, $url.'/quiz', $url.'/videos', '/api/v1/versions/'.$versionId.'/attachments'] as $endpoint) {
            $this->getJson($endpoint)->assertNotFound();
        }
        $this->putJson('/api/learning/articles/'.$article->id.'/completion')->assertNotFound();
        $this->putJson('/api/learning/articles/'.$article->id.'/enrollment')->assertNotFound();
        $this->getJson('/api/v1/articles')->assertJsonMissing(['id' => $article->id]);
        foreach ([$student, $owner, $this->createUserWithRole('contributor')] as $actor) {
            $this->actingAs($actor, 'sanctum')->postJson($restore)->assertForbidden();
        }
        foreach (['article_enrollments', 'article_completions', 'bookmarks'] as $table) {
            $this->assertDatabaseHas($table, ['article_id' => $article->id, 'user_id' => $student->id]);
        }
        $this->actingAs($admin, 'sanctum')->postJson($restore)->assertOk()
            ->assertJsonPath('data.status', 'published')->assertJsonPath('data.published_version_id', $versionId);
        $this->assertFalse(Article::findOrFail($article->id)->trashed());
        $this->postJson($restore)->assertNotFound();
        $this->actingAs($student, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.is_bookmarked', true);
    }

    public function test_deleted_course_attachments_cannot_be_deleted_even_by_admin(): void
    {
        $owner = $this->createUserWithRole('contributor');
        $article = app(ArticleService::class)->create(['title' => 'Attached', 'content' => 'Body'], $owner);
        $version = $article->versions()->firstOrFail();
        $this->actingAs($owner, 'sanctum');
        $attachment = $this->postJson('/api/v1/versions/'.$version->id.'/attachments', [
            'object_key' => 'courses/lesson.pdf', 'file_name' => 'lesson.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 100,
        ])->assertCreated()->json('data.id');
        $this->deleteJson('/api/v1/articles/'.$article->id)->assertOk();
        foreach ([$owner, $this->createUserWithRole('user'), $this->createUserWithRole('admin')] as $actor) {
            $this->actingAs($actor, 'sanctum')->deleteJson('/api/v1/attachments/'.$attachment)->assertNotFound();
        }
        $this->assertDatabaseHas('article_attachments', ['id' => $attachment]);
    }

    public function test_restore_retains_draft_and_archived_visibility(): void
    {
        $owner = $this->createUserWithRole('contributor');
        $admin = $this->createUserWithRole('admin');
        $student = $this->createUserWithRole('user');
        $service = app(ArticleService::class);
        foreach (['draft', 'archived'] as $status) {
            $article = $service->create(['title' => 'Hidden '.$status, 'content' => 'Body'], $owner);
            if ($status === 'archived') {
                $article = $service->archive($service->publish($article));
            }
            $versionId = $article->published_version_id;
            $article->delete();
            $this->actingAs($admin, 'sanctum')
                ->postJson('/api/v1/contributor/courses/'.$article->id.'/restore')->assertOk()
                ->assertJsonPath('data.status', $status)->assertJsonPath('data.published_version_id', $versionId);
            $this->actingAs($student, 'sanctum')->getJson('/api/v1/articles/'.$article->id)->assertForbidden();
        }
    }

    public function test_video_management_permissions_reorder_duplicates_and_preserve_learning(): void
    {
        $owner = $this->createUserWithRole('contributor');
        $student = $this->createUserWithRole('user');
        $admin = $this->createUserWithRole('admin');
        $service = app(ArticleService::class);
        $article = $service->publish($service->create(['title' => 'Videos', 'content' => 'Body'], $owner));
        $url = '/api/v1/articles/'.$article->id.'/videos';
        $payload = ['videos' => [
            ['video_id' => 'abcdefghijk', 'title' => 'First'],
            ['video_id' => '12345678901', 'title' => 'Second'],
            ['video_id' => 'abcdefghijk', 'title' => 'Repeat'],
        ]];
        $this->putJson($url, $payload)->assertUnauthorized();
        foreach ([$student, $this->createUserWithRole('contributor')] as $actor) {
            $this->actingAs($actor, 'sanctum')->putJson($url, $payload)->assertForbidden();
            $this->getJson($url.'/draft')->assertForbidden();
        }
        $this->actingAs($student, 'sanctum')->putJson('/api/learning/articles/'.$article->id.'/completion')->assertOk();
        $this->actingAs($owner, 'sanctum')->putJson($url, $payload)->assertOk();
        $this->getJson($url.'/draft')->assertOk()->assertJsonPath('data.total', 3);
        $rows = DB::table('course_video_items')->where('article_id', $article->id)->orderBy('position')->get();
        foreach ($rows as $index => $row) {
            DB::table('course_video_items')->where('id', $row->id)->update(['duration_seconds' => 100 + $index]);
        }
        $reordered = ['videos' => [$payload['videos'][1], $payload['videos'][0], $payload['videos'][2]]];
        $this->actingAs($admin, 'sanctum')->putJson($url, $reordered)->assertOk();
        foreach ([1, 0, 2] as $position => $original) {
            $this->assertDatabaseHas('course_video_items', [
                'id' => $rows[$original]->id, 'position' => $position + 1, 'duration_seconds' => 100 + $original,
            ]);
        }
        $this->putJson($url, ['videos' => [['video_id' => 'invalid', 'title' => 'Bad']]])->assertUnprocessable();
        $this->assertDatabaseCount('course_video_items', 3);
        $this->assertDatabaseHas('article_completions', ['article_id' => $article->id, 'user_id' => $student->id]);
        $this->deleteJson('/api/v1/articles/'.$article->id)->assertOk();
        $this->putJson($url, $payload)->assertNotFound();
        $this->getJson($url.'/draft')->assertNotFound();
        $this->assertDatabaseCount('course_video_items', 3);
        $this->postJson('/api/v1/contributor/courses/'.$article->id.'/restore')->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.videos.0.video_id', '12345678901');
    }
}
