<?php

namespace Tests\Feature\Auth;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-21 03:00:00+00'));
        foreach (['user', 'contributor', 'admin'] as $name) {
            Role::insert(['id' => (string) Str::uuid(), 'name' => $name]);
        }
        DB::table('visit_tracking_settings')->update(['started_at' => '2026-12-18 03:00:00+00']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_admin_can_read_reports_and_authorization_precedes_validation(): void
    {
        $this->getJson('/api/admin/reports')->assertUnauthorized();
        foreach (['user', 'contributor'] as $role) {
            Sanctum::actingAs($this->actor($role));
            $this->getJson('/api/admin/reports?days=invalid')->assertForbidden();
        }
        Sanctum::actingAs($this->actor('admin'));
        $this->getJson('/api/admin/reports?days=7')->assertOk()->assertJsonCount(7, 'data.daily');
    }

    public function test_report_parameters_are_validated(): void
    {
        Sanctum::actingAs($this->actor('admin'));
        foreach (['days=8' => 'days', 'days=abc' => 'days', 'page=0' => 'page', 'filter=unknown' => 'filter'] as $query => $field) {
            $this->getJson('/api/admin/reports?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_visits_require_authentication_and_are_unique_per_user_and_vietnam_day(): void
    {
        $this->postJson('/api/activity/visit')->assertUnauthorized();
        $actor = $this->actor();
        Sanctum::actingAs($actor);
        Carbon::setTestNow(Carbon::parse('2026-12-20 16:59:59+00'));
        $this->postJson('/api/activity/visit')->assertOk();
        $this->postJson('/api/activity/visit')->assertOk();
        $this->assertDatabaseCount('daily_user_visits', 1);
        $this->assertDatabaseHas('daily_user_visits', ['user_id' => $actor->id, 'visit_date' => '2026-12-20']);
        Carbon::setTestNow(Carbon::parse('2026-12-20 17:00:00+00'));
        $this->postJson('/api/activity/visit')->assertOk();
        $this->assertDatabaseCount('daily_user_visits', 2);
        $this->assertDatabaseHas('daily_user_visits', ['user_id' => $actor->id, 'visit_date' => '2026-12-21']);
    }

    public function test_daily_series_zero_fills_and_excludes_deleted_accounts(): void
    {
        $admin = $this->actor('admin');
        $gone = $this->actor();
        DB::table('users')->where('id', $admin->id)->update(['created_at' => '2026-12-20 17:00:00+00']);
        DB::table('users')->where('id', $gone->id)->update(['created_at' => '2026-12-20 17:00:00+00']);
        foreach ([$admin, $gone] as $user) {
            Sanctum::actingAs($user);
            $this->postJson('/api/activity/visit')->assertOk();
        }
        $gone->delete();
        Sanctum::actingAs($admin);
        $daily = $this->getJson('/api/admin/reports?days=7')->assertOk()->json('data.daily');
        $this->assertCount(7, $daily);
        $this->assertSame('2026-12-15', $daily[0]['date']);
        $this->assertNull($daily[0]['visits']);
        $this->assertSame(0, $daily[4]['visits']);
        $this->assertSame(['date' => '2026-12-21', 'signups' => 1, 'visits' => 1, 'active_users' => 0, 'activities' => 0], $daily[6]);
    }

    public function test_course_counts_filters_and_leaderboards_exclude_authors_and_deleted_students(): void
    {
        $author = $this->actor('contributor');
        $student = $this->actor();
        $gone = $this->actor();
        $popular = $this->course($author, 'Popular');
        $old = $this->course($author, 'Old enrollment');
        $never = $this->course($author, 'Never started');
        foreach ([$author, $student, $gone] as $user) {
            $this->enroll($user, $popular, '2026-12-20 17:00:00+00');
            DB::table('article_completions')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'article_id' => $popular, 'completed_at' => now()]);
        }
        $this->enroll($student, $old, '2026-11-01 00:00:00+00');
        $gone->delete();
        Sanctum::actingAs($this->actor('admin'));
        $report = $this->getJson('/api/admin/reports?days=7')->assertOk()->json('data');
        $this->assertSame(3, $report['courses']['total']);
        $this->assertSame($popular, $report['courses']['items'][0]['id']);
        $this->assertEquals(1, $report['courses']['items'][0]['enrollments']);
        $this->assertEquals(1, $report['courses']['items'][0]['completions']);
        $this->assertCount(1, $report['top_users']);
        $this->assertSame($student->id, $report['top_users'][0]['id']);
        $this->assertEquals(3, $report['contributors'][0]['published']);
        $this->assertEquals(1, $report['contributors'][0]['enrollments']);
        $this->getJson('/api/admin/reports?days=7&filter=never')->assertOk()->assertJsonPath('data.courses.total', 1)->assertJsonPath('data.courses.items.0.id', $never);
        $this->getJson('/api/admin/reports?days=7&filter=period')->assertOk()->assertJsonPath('data.courses.total', 2);
    }

    public function test_courses_are_paginated_and_unpublished_or_deleted_courses_are_hidden(): void
    {
        $author = $this->actor('contributor');
        for ($i = 0; $i < 12; $i++) $this->course($author, sprintf('Course %02d', $i));
        $draft = $this->course($author, 'Draft');
        DB::table('articles')->where('id', $draft)->update(['status' => 'draft']);
        $deleted = $this->course($author, 'Deleted');
        DB::table('articles')->where('id', $deleted)->update(['deleted_at' => now()]);
        Sanctum::actingAs($this->actor('admin'));
        $this->getJson('/api/admin/reports?days=7')->assertOk()->assertJsonCount(10, 'data.courses.items')->assertJsonPath('data.courses.total', 12)->assertJsonPath('data.courses.last_page', 2);
        $this->getJson('/api/admin/reports?days=7&page=2')->assertOk()->assertJsonCount(2, 'data.courses.items')->assertJsonPath('data.courses.items.0.title', 'Course 10');
    }

    public function test_daily_activity_deduplicates_course_and_roadmap_completion_on_the_same_vietnam_day(): void
    {
        $student = $this->actor();
        $course = $this->course($this->actor('contributor'), 'Linked course');
        $roadmap = \App\Models\LearningRoadmap::create(['user_id' => $student->id, 'title' => 'Learning', 'goal' => 'Learn', 'status' => 'active']);
        foreach ([$course, null] as $position => $articleId) {
            $item = \App\Models\RoadmapItem::create(['roadmap_id' => $roadmap->id, 'title' => 'Step '.$position, 'position' => $position + 1, 'status' => 'completed', 'article_id' => $articleId]);
            DB::table('learning_progress')->insert(['id' => (string) Str::uuid(), 'roadmap_item_id' => $item->id, 'status' => 'completed', 'completed_at' => '2026-12-20 17:00:00+00']);
        }
        DB::table('article_completions')->insert(['id' => (string) Str::uuid(), 'user_id' => $student->id, 'article_id' => $course, 'completed_at' => '2026-12-21 03:00:00+00']);
        Sanctum::actingAs($this->actor('admin'));
        $this->getJson('/api/admin/reports?days=7')->assertOk()
            ->assertJsonPath('data.daily.6.activities', 2)
            ->assertJsonPath('data.daily.6.active_users', 1);
    }

    private function actor(string $role = 'user'): User
    {
        $user = new User(['name' => 'Report '.$role, 'email' => Str::uuid().'@example.com', 'password' => 'password']);
        $user->forceFill(['status' => 'active'])->save();
        $user->roles()->attach(Role::where('name', $role)->value('id'));
        return $user;
    }

    private function enroll(User $user, string $article, string $at): void
    {
        DB::table('article_enrollments')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'article_id' => $article, 'started_at' => $at]);
    }

    private function course(User $author, string $title): string
    {
        $id = (string) Str::uuid();
        $version = (string) Str::uuid();
        DB::table('articles')->insert(['id' => $id, 'author_id' => $author->id, 'slug' => Str::uuid(), 'status' => 'draft']);
        DB::table('article_versions')->insert(['id' => $version, 'article_id' => $id, 'version_no' => 1, 'title' => $title, 'content' => 'Body', 'created_by' => $author->id]);
        DB::table('articles')->where('id', $id)->update(['status' => 'published', 'published_version_id' => $version, 'published_at' => now()]);
        return $id;
    }
}
