<?php

namespace Tests\Feature\Learning;

use App\Models\ArticleCompletion;
use App\Models\LearningRoadmap;
use App\Models\RoadmapItem;
use App\Models\User;
use App\Services\Learning\RoadmapProgressService;
use App\Services\Learning\RoadmapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ACT-BE-01..05: course completion, roadmap sync and the activity it feeds. */
class ArticleCompletionTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_guest_is_rejected(): void
    {
        $id = (string) Str::uuid();
        $this->putJson("/api/learning/articles/{$id}/completion")->assertUnauthorized();
        $this->deleteJson("/api/learning/articles/{$id}/completion")->assertUnauthorized();
        $this->getJson('/api/learning/completions')->assertUnauthorized();
    }

    public function test_only_published_articles_can_be_marked(): void
    {
        $user = $this->user();
        $draft = $this->article($user, 'Draft', false);
        Sanctum::actingAs($user);

        $this->putJson("/api/learning/articles/{$draft}/completion")->assertNotFound();
        $this->putJson('/api/learning/articles/'.Str::uuid().'/completion')->assertNotFound();
        $this->assertDatabaseCount('article_completions', 0);
    }

    public function test_marking_is_idempotent_and_keeps_the_first_time(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'SQL', true);
        Sanctum::actingAs($user);

        Carbon::setTestNow('2026-11-10 02:00:00');
        $this->putJson("/api/learning/articles/{$article}/completion")
            ->assertOk()
            ->assertJsonPath('data.article_id', $article)
            ->assertJsonPath('data.completed_at', '2026-11-10T02:00:00+00:00');

        Carbon::setTestNow('2026-11-11 02:00:00');
        $this->putJson("/api/learning/articles/{$article}/completion")
            ->assertOk()
            ->assertJsonPath('data.completed_at', '2026-11-10T02:00:00+00:00');
        $this->assertDatabaseCount('article_completions', 1);

        $this->getJson('/api/learning/completions?article_ids[]='.$article)
            ->assertOk()
            ->assertJsonPath('data', [['article_id' => $article, 'completed_at' => '2026-11-10T02:00:00+00:00']]);
        $this->getJson('/api/learning/completions?article_ids[]='.Str::uuid())
            ->assertOk()
            ->assertJsonPath('data', []);
        $this->getJson('/api/learning/completions?article_ids[]=nope')->assertUnprocessable();
    }

    public function test_unmarking_is_idempotent(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'SQL', true);
        Sanctum::actingAs($user);

        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();
        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->assertDatabaseCount('article_completions', 0);
    }

    public function test_completions_are_private_to_each_user(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $article = $this->article($owner, 'SQL', true);
        Sanctum::actingAs($owner);
        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();

        Sanctum::actingAs($other);
        $this->getJson('/api/learning/completions')->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/learning/activity/recent')->assertOk()->assertJsonPath('meta.total', 0);
        // Unmarking only touches the caller's own row.
        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->assertDatabaseHas('article_completions', ['user_id' => $owner->id, 'article_id' => $article]);
    }

    public function test_marking_syncs_only_the_callers_own_roadmap_steps(): void
    {
        $owner = $this->user();
        $other = $this->user();
        $article = $this->article($owner, 'SQL', true);
        $mine = $this->roadmapFor($owner);
        $pending = $this->item($mine, 1, 'pending', $article);
        $skipped = $this->item($mine, 2, 'skipped', $article);
        $unrelated = $this->item($mine, 3, 'pending', null);
        $theirs = $this->item($this->roadmapFor($other), 1, 'pending', $article);
        Sanctum::actingAs($owner);

        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();
        $this->assertSame('completed', $pending->fresh()->status);
        $this->assertDatabaseHas('learning_progress', ['roadmap_item_id' => $pending->id, 'status' => 'completed']);
        $this->assertSame('skipped', $skipped->fresh()->status);
        $this->assertSame('pending', $unrelated->fresh()->status);
        $this->assertSame('pending', $theirs->fresh()->status);

        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->assertSame('in_progress', $pending->fresh()->status);
        $this->assertDatabaseHas('learning_progress', ['roadmap_item_id' => $pending->id, 'status' => 'in_progress', 'completed_at' => null]);
        $this->assertSame('skipped', $skipped->fresh()->status);
    }

    public function test_a_step_added_after_course_completion_starts_completed(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'SQL', true);
        Sanctum::actingAs($user);
        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();

        $item = app(RoadmapService::class)->createItem($this->roadmapFor($user), [
            'title' => 'Learn SQL', 'position' => 1, 'article_id' => $article,
        ]);
        $this->assertSame('completed', $item->status);
        $this->assertDatabaseHas('learning_progress', [
            'roadmap_item_id' => $item->id, 'status' => 'completed', 'status_source' => 'course',
        ]);
        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->assertSame('in_progress', $item->fresh()->status);
    }

    public function test_unmarking_a_course_preserves_manually_completed_steps(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'SQL', true);
        $item = $this->item($this->roadmapFor($user), 1, 'pending', $article);
        app(RoadmapProgressService::class)->update($item, 'completed');
        Sanctum::actingAs($user);

        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();
        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->assertSame('completed', $item->fresh()->status);
        $this->assertDatabaseHas('learning_progress', [
            'roadmap_item_id' => $item->id, 'status' => 'completed', 'status_source' => 'manual',
        ]);
    }

    public function test_progress_source_migration_backfills_old_steps_without_overwriting_manual_or_skipped(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'SQL', true);
        $roadmap = $this->roadmapFor($user);
        $pending = $this->item($roadmap, 1, 'pending', $article);
        $inProgress = $this->item($roadmap, 2, 'pending', $article);
        $manual = $this->item($roadmap, 3, 'pending', $article);
        $skipped = $this->item($roadmap, 4, 'skipped', $article);
        $otherUserItem = $this->item($this->roadmapFor($this->user()), 1, 'pending', $article);
        app(RoadmapProgressService::class)->update($inProgress, 'in_progress');
        app(RoadmapProgressService::class)->update($manual, 'completed');
        ArticleCompletion::query()->create([
            'user_id' => $user->id, 'article_id' => $article, 'completed_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_19_000001_track_roadmap_progress_source.php');
        $migration->down();
        $migration->up();

        $this->assertSame('completed', $pending->fresh()->status);
        $this->assertSame('completed', $inProgress->fresh()->status);
        $this->assertSame('completed', $manual->fresh()->status);
        $this->assertSame('skipped', $skipped->fresh()->status);
        $this->assertSame('pending', $otherUserItem->fresh()->status);
        $this->assertDatabaseHas('learning_progress', ['roadmap_item_id' => $pending->id, 'status_source' => 'course']);
        $this->assertDatabaseHas('learning_progress', ['roadmap_item_id' => $inProgress->id, 'status_source' => 'course']);
        $this->assertDatabaseHas('learning_progress', ['roadmap_item_id' => $manual->id, 'status_source' => 'manual']);
        $this->assertDatabaseMissing('learning_progress', ['roadmap_item_id' => $skipped->id]);
    }

    public function test_relinking_a_course_sheds_only_automatic_completion(): void
    {
        $user = $this->user();
        $old = $this->article($user, 'SQL', true);
        $new = $this->article($user, 'Python', true);
        Sanctum::actingAs($user);
        $this->putJson("/api/learning/articles/{$old}/completion")->assertOk();
        $service = app(RoadmapService::class);
        $item = $service->createItem($this->roadmapFor($user), [
            'title' => 'Learn SQL', 'position' => 1, 'article_id' => $old,
        ]);
        $this->assertSame('completed', $item->status);

        $item = $service->updateItem($item, ['article_id' => $new]);
        $this->assertSame('in_progress', $item->status);
        $this->assertDatabaseHas('learning_progress', ['roadmap_item_id' => $item->id, 'status_source' => 'manual']);
        $this->putJson("/api/learning/articles/{$new}/completion")->assertOk();
        $this->assertSame('completed', $item->fresh()->status);
        $this->assertDatabaseHas('learning_progress', ['roadmap_item_id' => $item->id, 'status_source' => 'course']);
    }

    public function test_a_course_outside_any_roadmap_counts_in_heatmap_and_history(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'Docker', true);
        Sanctum::actingAs($user);

        // 2026-11-09 18:00 UTC is 10 November in Vietnam.
        Carbon::setTestNow('2026-11-09 18:00:00');
        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();

        $this->getJson('/api/learning/activity?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('data', [['date' => '2026-11-10', 'count' => 1]]);
        $this->getJson('/api/learning/activity/recent')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.type', 'course')
            ->assertJsonPath('data.0.article_id', $article)
            ->assertJsonPath('data.0.article_title', 'Docker')
            ->assertJsonPath('data.0.item_id', null)
            ->assertJsonPath('data.0.roadmap_id', null)
            ->assertJsonPath('data.0.completed_at', '2026-11-09T18:00:00+00:00');
        $this->getJson('/api/learning/activity/recent?date=2026-11-10')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/learning/activity/recent?date=2026-11-09')->assertOk()->assertJsonPath('meta.total', 0);

        $this->deleteJson("/api/learning/articles/{$article}/completion")->assertNoContent();
        $this->getJson('/api/learning/activity?from=2026-11-01&to=2026-11-30')->assertOk()->assertJsonPath('data', []);
    }

    public function test_a_course_and_its_synced_step_on_the_same_day_count_once(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'SQL', true);
        $other = $this->article($user, 'Git', true);
        $roadmap = $this->roadmapFor($user);
        $this->item($roadmap, 1, 'pending', $article);
        Sanctum::actingAs($user);

        Carbon::setTestNow('2026-11-05 02:00:00');
        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();
        $this->putJson("/api/learning/articles/{$other}/completion")->assertOk();

        $this->getJson('/api/learning/activity?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('data', [['date' => '2026-11-05', 'count' => 2]]);
        $this->getJson('/api/learning/activity/recent')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.type', 'course')
            ->assertJsonPath('data.1.type', 'course');
    }

    public function test_a_step_completed_on_another_day_still_counts_on_its_own_day(): void
    {
        $user = $this->user();
        $article = $this->article($user, 'SQL', true);
        $roadmap = $this->roadmapFor($user);
        $step = $this->item($roadmap, 1, 'completed', $article);
        DB::table('learning_progress')->insert([
            'id' => (string) Str::uuid(), 'roadmap_item_id' => $step->id, 'status' => 'completed',
            'started_at' => '2026-11-03 02:00:00+00', 'completed_at' => '2026-11-03 02:00:00+00', 'updated_at' => '2026-11-03 02:00:00+00',
        ]);
        Sanctum::actingAs($user);

        Carbon::setTestNow('2026-11-05 02:00:00');
        $this->putJson("/api/learning/articles/{$article}/completion")->assertOk();

        $this->getJson('/api/learning/activity?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonPath('data', [['date' => '2026-11-03', 'count' => 1], ['date' => '2026-11-05', 'count' => 1]]);
        $this->getJson('/api/learning/activity/recent')
            ->assertOk()
            ->assertJsonPath('data.0.type', 'course')
            ->assertJsonPath('data.1.type', 'roadmap_step')
            ->assertJsonPath('data.1.item_id', $step->id);
    }

    private function item(LearningRoadmap $roadmap, int $position, string $status, ?string $articleId): RoadmapItem
    {
        // `status` is not mass assignable (learning_progress is authoritative): set the mirror directly.
        $item = RoadmapItem::query()->create(['roadmap_id' => $roadmap->id, 'title' => "Step {$position}", 'position' => $position, 'article_id' => $articleId]);
        $item->forceFill(['status' => $status])->save();

        return $item;
    }

    private function article(User $author, string $title, bool $published): string
    {
        $id = (string) Str::uuid();
        DB::table('articles')->insert(['id' => $id, 'author_id' => $author->id, 'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
        $versionId = (string) Str::uuid();
        DB::table('article_versions')->insert(['id' => $versionId, 'article_id' => $id, 'version_no' => 1, 'title' => $title, 'content' => 'Body', 'created_by' => $author->id, 'created_at' => now()]);
        if ($published) {
            DB::table('articles')->where('id', $id)->update(['status' => 'published', 'published_version_id' => $versionId, 'published_at' => now()]);
        }

        return $id;
    }

    private function user(): User
    {
        $user = new User(['name' => 'Completion User', 'email' => fake()->unique()->safeEmail(), 'password' => 'password', 'status' => 'active']);
        $user->id = (string) Str::uuid();
        $user->save();

        return $user;
    }

    private function roadmapFor(User $user): LearningRoadmap
    {
        return LearningRoadmap::query()->create(['user_id' => $user->id, 'title' => 'Mine', 'goal' => 'Learn', 'status' => 'active']);
    }
}
