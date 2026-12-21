<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminReportService
{
    private const TZ = 'Asia/Ho_Chi_Minh';

    public function recordVisit(User $user): void
    {
        DB::table('daily_user_visits')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'user_id' => $user->getKey(),
            'visit_date' => now(self::TZ)->toDateString(),
        ]);
    }

    public function report(int $days, int $page, string $filter): array
    {
        $today = Carbon::now(self::TZ)->startOfDay();
        $from = $today->copy()->subDays($days - 1)->utc()->format('Y-m-d H:i:sP');
        $until = $today->copy()->addDay()->utc()->format('Y-m-d H:i:sP');
        $activeUsers = fn (Builder $q) => $q->whereNull('users.deleted_at');
        $enrollments = DB::table('article_enrollments as e')->join('users', 'users.id', '=', 'e.user_id')
            ->join('articles as a', 'a.id', '=', 'e.article_id')->whereNull('users.deleted_at')
            ->whereColumn('e.user_id', '!=', 'a.author_id')->where('e.started_at', '>=', $from)->where('e.started_at', '<', $until)
            ->selectRaw('e.article_id, count(*) as total')->groupBy('e.article_id');
        $completions = DB::table('article_completions as c')->join('users', 'users.id', '=', 'c.user_id')
            ->join('articles as a', 'a.id', '=', 'c.article_id')->whereNull('users.deleted_at')
            ->whereColumn('c.user_id', '!=', 'a.author_id')->where('c.completed_at', '>=', $from)->where('c.completed_at', '<', $until)
            ->selectRaw('c.article_id, count(*) as total')->groupBy('c.article_id');
        $ever = DB::table('article_enrollments as e')->join('users', 'users.id', '=', 'e.user_id')
            ->join('articles as a', 'a.id', '=', 'e.article_id')->whereNull('users.deleted_at')
            ->whereColumn('e.user_id', '!=', 'a.author_id')->selectRaw('e.article_id, count(*) as total')->groupBy('e.article_id');

        $courses = DB::table('articles as a')->join('users as author', 'author.id', '=', 'a.author_id')
            ->join('article_versions as v', 'v.id', '=', 'a.published_version_id')
            ->leftJoinSub($enrollments, 'en', 'en.article_id', '=', 'a.id')
            ->leftJoinSub($completions, 'co', 'co.article_id', '=', 'a.id')
            ->leftJoinSub($ever, 'ev', 'ev.article_id', '=', 'a.id')
            ->whereNull('a.deleted_at')->whereNull('author.deleted_at')->where('a.status', 'published');
        $summaryCourses = clone $courses;
        if ($filter === 'never') $courses->whereNull('ev.total');
        if ($filter === 'period') $courses->whereNull('en.total');
        $coursePage = $courses->selectRaw('a.id, v.title, author.name as author, COALESCE(en.total, 0) as enrollments, COALESCE(co.total, 0) as completions')
            ->orderByDesc('enrollments')->orderBy('v.title')->orderBy('a.id')->paginate(10, ['*'], 'page', $page);

        $contributors = $summaryCourses->join('user_roles as ur', 'ur.user_id', '=', 'author.id')
            ->join('roles as r', 'r.id', '=', 'ur.role_id')->where('r.name', 'contributor')
            ->groupBy('author.id', 'author.name')
            ->selectRaw('author.id, author.name, count(*) filter (where a.published_at >= ? and a.published_at < ?) as published, count(*) filter (where en.total > 0) as courses_with_learners, sum(coalesce(en.total, 0)) as enrollments, sum(coalesce(co.total, 0)) as completions', [$from, $until])
            ->havingRaw('count(*) filter (where a.published_at >= ? and a.published_at < ?) > 0', [$from, $until])
            ->orderByDesc('published')->orderBy('author.name')->orderBy('author.id')->limit(10)->get();

        $topUsers = DB::table('article_completions as c')->join('users', 'users.id', '=', 'c.user_id')
            ->join('articles as a', 'a.id', '=', 'c.article_id')->whereNull('users.deleted_at')->whereNull('a.deleted_at')
            ->whereColumn('c.user_id', '!=', 'a.author_id')->where('c.completed_at', '>=', $from)->where('c.completed_at', '<', $until)
            ->selectRaw('users.id, users.name, count(*) as total')->groupBy('users.id', 'users.name')
            ->orderByDesc('total')->orderBy('users.name')->orderBy('users.id')->limit(10)->get();

        $signups = DB::table('users')->tap($activeUsers)->where('created_at', '>=', $from)->where('created_at', '<', $until)
            ->selectRaw('(created_at AT TIME ZONE ?)::date as day, count(*) as total', [self::TZ])->groupBy('day')->pluck('total', 'day');
        $visits = DB::table('daily_user_visits as v')->join('users', 'users.id', '=', 'v.user_id')->tap($activeUsers)
            ->where('v.visit_date', '>=', $today->copy()->subDays($days - 1)->toDateString())->where('v.visit_date', '<=', $today->toDateString())
            ->selectRaw('v.visit_date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $courseActivity = DB::table('article_completions as c')->join('users', 'users.id', '=', 'c.user_id')->tap($activeUsers)
            ->where('c.completed_at', '>=', $from)->where('c.completed_at', '<', $until)->select('c.user_id', 'c.completed_at');
        $stepActivity = DB::table('learning_progress as p')->join('roadmap_items as i', 'i.id', '=', 'p.roadmap_item_id')
            ->join('learning_roadmaps as road', 'road.id', '=', 'i.roadmap_id')->join('users', 'users.id', '=', 'road.user_id')->tap($activeUsers)
            ->where('p.status', 'completed')->where('p.completed_at', '>=', $from)->where('p.completed_at', '<', $until)
            ->whereNotExists(function (Builder $q): void {
                $q->selectRaw('1')->from('article_completions as c')->whereColumn('c.user_id', 'road.user_id')
                    ->whereColumn('c.article_id', 'i.article_id')->whereRaw('(c.completed_at AT TIME ZONE ?)::date = (p.completed_at AT TIME ZONE ?)::date', [self::TZ, self::TZ]);
            })->select('road.user_id', 'p.completed_at');
        $activity = DB::query()->fromSub($courseActivity->unionAll($stepActivity), 'activity')
            ->selectRaw('(completed_at AT TIME ZONE ?)::date as day, count(*) as total, count(distinct user_id) as users', [self::TZ])
            ->groupBy('day')->get()->keyBy('day');
        $startedAt = DB::table('visit_tracking_settings')->min('started_at');
        $trackingStart = $startedAt === null ? null : Carbon::parse($startedAt)->setTimezone(self::TZ)->toDateString();
        $daily = [];
        for ($day = $today->copy()->subDays($days - 1); $day->lte($today); $day->addDay()) {
            $date = $day->toDateString();
            $daily[] = ['date' => $date, 'signups' => (int) ($signups[$date] ?? 0), 'visits' => $trackingStart === null || $date <= $trackingStart ? null : (int) ($visits[$date] ?? 0),
                'active_users' => (int) ($activity[$date]->users ?? 0), 'activities' => (int) ($activity[$date]->total ?? 0)];
        }
        return ['top_users' => $topUsers, 'contributors' => $contributors, 'daily' => $daily,
            'courses' => ['items' => $coursePage->items(), 'page' => $coursePage->currentPage(), 'last_page' => $coursePage->lastPage(), 'total' => $coursePage->total()]];
    }
}
