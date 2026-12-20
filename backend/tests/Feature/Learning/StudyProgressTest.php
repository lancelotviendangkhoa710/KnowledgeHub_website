<?php
namespace Tests\Feature\Learning;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class StudyProgressTest extends TestCase
{
    use RefreshDatabase;
    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }
    public function test_enrollment_schema_enables_rls_and_limits_policy_to_app_role(): void
    {
        $table = DB::table('pg_class')->where('oid', DB::raw("'public.article_enrollments'::regclass"))->first();
        $this->assertTrue((bool) $table->relrowsecurity);
        $policies = DB::table('pg_policies')->where('schemaname', 'public')->where('tablename', 'article_enrollments')->get();
        if (DB::table('pg_roles')->where('rolname', 'knowledgehub_app')->exists()) {
            $this->assertCount(1, $policies);
            $this->assertSame('article_enrollments_app_access', $policies[0]->policyname);
            $this->assertSame('{knowledgehub_app}', $policies[0]->roles);
            $this->assertSame('ALL', $policies[0]->cmd);
            $this->assertSame('true', $policies[0]->qual);
            $this->assertSame('true', $policies[0]->with_check);
        } else {
            $this->assertCount(0, $policies);
        }
    }
    public function test_guest_cannot_read_or_start(): void
    {
        $this->getJson('/api/learning/study-progress')->assertUnauthorized();
        $this->putJson('/api/learning/articles/'.Str::uuid().'/enrollment')->assertUnauthorized();
    }
    public function test_explicit_start_is_idempotent_private_and_published_only(): void
    {
        $user = $this->user(); $id = $this->article($user, 'SQL', true);
        $draft = $this->article($user, 'Draft', false);
        Sanctum::actingAs($user);
        $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonCount(0, 'data.courses');
        Carbon::setTestNow('2026-12-20 02:00:00');
        $this->putJson("/api/learning/articles/{$id}/enrollment")->assertOk();
        Carbon::setTestNow('2026-12-21 02:00:00');
        $this->putJson("/api/learning/articles/{$id}/enrollment")->assertOk()->assertJsonPath('data.started_at', '2026-12-20T02:00:00+00:00');
        $this->putJson("/api/learning/articles/{$draft}/enrollment")->assertNotFound();
        $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonPath('data.courses.0.status', 'in_progress');
        $this->putJson("/api/learning/articles/{$id}/completion")->assertOk();
        DB::table('articles')->where('id', $id)->update(['status' => 'archived']);
        $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonPath('data.courses.0.status', 'completed')->assertJsonPath('data.courses.0.url', null);
        Sanctum::actingAs($this->user());
        $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonCount(0, 'data.courses');
        $this->assertDatabaseCount('article_enrollments', 1);
    }
    public function test_recommendations_match_category_and_exclude_started_and_completed(): void
    {
        $user = $this->user();
        $category = (string) Str::uuid();
        DB::table('categories')->insert(['id' => $category, 'name' => 'SQL', 'slug' => 'sql', 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        for ($i=0; $i<8; $i++) {
            $ids[] = $id = $this->article($user, 'SQL '.$i, true);
            DB::table('articles')->where('id', $id)->update(['category_id' => $category]);
        }
        Sanctum::actingAs($user);
        $this->putJson("/api/learning/articles/{$ids[0]}/enrollment")->assertOk();
        $this->putJson("/api/learning/articles/{$ids[1]}/completion")->assertOk();
        $response = $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonCount(4, 'data.recommendations');
        $suggested = array_column($response->json('data.recommendations'), 'article_id');
        $this->assertNotContains($ids[0], $suggested);
        $this->assertNotContains($ids[1], $suggested);
    }
    public function test_recommendations_use_only_own_active_roadmap_categories_and_exclude_its_courses(): void
    {
        $user = $this->user(); $other = $this->user();
        $category = (string) Str::uuid();
        DB::table('categories')->insert(['id' => $category, 'name' => 'Roadmap topic', 'slug' => 'roadmap-topic', 'created_at' => now(), 'updated_at' => now()]);
        $linked = $this->article($user, 'Linked', true);
        $suggested = $this->article($user, 'Suggested', true);
        DB::table('articles')->whereIn('id', [$linked, $suggested])->update(['category_id' => $category]);
        $map = \App\Models\LearningRoadmap::query()->create(['user_id' => $other->id, 'title' => 'Private', 'goal' => 'Learn', 'status' => 'active']);
        \App\Models\RoadmapItem::query()->create(['roadmap_id' => $map->id, 'article_id' => $linked, 'title' => 'Step', 'position' => 1]);
        Sanctum::actingAs($user);
        $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonCount(0, 'data.recommendations');
        $map->update(['user_id' => $user->id]);
        $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonCount(1, 'data.recommendations')->assertJsonPath('data.recommendations.0.article_id', $suggested);
        $map->update(['status' => 'archived']);
        $this->getJson('/api/learning/study-progress')->assertOk()->assertJsonCount(0, 'data.recommendations');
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

}
