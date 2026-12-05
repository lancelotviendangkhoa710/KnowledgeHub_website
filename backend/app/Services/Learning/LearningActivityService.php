<?php

namespace App\Services\Learning;

use App\Models\Article;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PRF-06, PRF-07, ACT-BE-04, ACT-BE-05: learning activity of one user.
 *
 * Two kinds of activity are read:
 * - `roadmap_step`: a step of the user's own roadmap completed (`learning_progress.completed_at`);
 * - `course`: a course (article) the user marked as completed (`article_completions.completed_at`).
 *
 * Marking a course completes the roadmap steps pointing to it, so a step whose article was also
 * marked as a course on the same Vietnam day is not counted again: one course, one activity.
 * Days are Vietnam calendar days (UTC+7). Only the caller's own activity is read, whatever their role.
 */
class LearningActivityService
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const PER_PAGE = 10;

    public const TYPE_ROADMAP_STEP = 'roadmap_step';

    public const TYPE_COURSE = 'course';

    /**
     * Activities per day between two Vietnam calendar days (inclusive), days without activity omitted.
     *
     * @return list<array{date: string, count: int}>
     */
    public function daily(User $user, string $from, string $to): array
    {
        [$start, $end] = $this->bounds($from, $to);

        $counts = [];
        DB::query()
            ->fromSub($this->activities($user, $start, $end), 'activity')
            ->orderBy('completed_at')
            ->pluck('completed_at')
            ->each(function ($completedAt) use (&$counts): void {
                $day = Carbon::parse($completedAt)->setTimezone(self::TIMEZONE)->toDateString();
                $counts[$day] = ($counts[$day] ?? 0) + 1;
            });

        $result = [];
        foreach ($counts as $date => $count) {
            $result[] = ['date' => $date, 'count' => $count];
        }

        return $result;
    }

    /** Most recent activities, newest first, optionally limited to one Vietnam calendar day. */
    public function recent(User $user, int $page, ?string $date = null): LengthAwarePaginator
    {
        [$start, $end] = $date === null ? [null, null] : $this->bounds($date, $date);

        $paginator = DB::query()
            ->fromSub($this->activities($user, $start, $end), 'activity')
            ->orderByDesc('completed_at')
            ->orderBy('type')
            ->orderBy('sort_id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page);

        $paginator->getCollection()->transform(fn (object $row): array => [
            'type' => $row->type,
            'item_id' => $row->item_id,
            'item_title' => $row->item_title,
            'article_id' => $row->article_title === null ? null : $row->article_id,
            'article_title' => $row->article_title,
            'roadmap_id' => $row->roadmap_id,
            'roadmap_title' => $row->roadmap_title,
            'completed_at' => Carbon::parse($row->completed_at)->utc()->toIso8601String(),
        ]);

        return $paginator;
    }

    /** Both kinds of activity as one row set with the same columns, optionally inside [start, end). */
    private function activities(User $user, ?string $start, ?string $end): Builder
    {
        $steps = DB::table('learning_progress')
            ->join('roadmap_items', 'roadmap_items.id', '=', 'learning_progress.roadmap_item_id')
            ->join('learning_roadmaps', 'learning_roadmaps.id', '=', 'roadmap_items.roadmap_id')
            ->tap(fn (Builder $q) => $this->joinPublishedArticle($q, 'roadmap_items.article_id'))
            ->where('learning_roadmaps.user_id', $user->id)
            ->where('learning_progress.status', 'completed')
            ->whereNotNull('learning_progress.completed_at')
            // The same course marked completed the same Vietnam day is already one activity.
            ->whereNotExists(function (Builder $q) use ($user): void {
                $q->selectRaw('1')
                    ->from('article_completions')
                    ->where('article_completions.user_id', $user->id)
                    ->whereColumn('article_completions.article_id', 'roadmap_items.article_id')
                    ->whereRaw(
                        '(article_completions.completed_at AT TIME ZONE ?)::date = (learning_progress.completed_at AT TIME ZONE ?)::date',
                        [self::TIMEZONE, self::TIMEZONE],
                    );
            })
            ->select([
                DB::raw("'".self::TYPE_ROADMAP_STEP."' as type"),
                'learning_progress.id as sort_id',
                'roadmap_items.id as item_id',
                'roadmap_items.title as item_title',
                'roadmap_items.article_id as article_id',
                'article_versions.title as article_title',
                'learning_roadmaps.id as roadmap_id',
                'learning_roadmaps.title as roadmap_title',
                'learning_progress.completed_at as completed_at',
            ]);

        $courses = DB::table('article_completions')
            ->tap(fn (Builder $q) => $this->joinPublishedArticle($q, 'article_completions.article_id'))
            ->where('article_completions.user_id', $user->id)
            ->select([
                DB::raw("'".self::TYPE_COURSE."' as type"),
                'article_completions.id as sort_id',
                DB::raw('CAST(NULL AS uuid) as item_id'),
                DB::raw('CAST(NULL AS varchar) as item_title'),
                'article_completions.article_id as article_id',
                'article_versions.title as article_title',
                DB::raw('CAST(NULL AS uuid) as roadmap_id'),
                DB::raw('CAST(NULL AS varchar) as roadmap_title'),
                'article_completions.completed_at as completed_at',
            ]);

        if ($start !== null && $end !== null) {
            $steps->where('learning_progress.completed_at', '>=', $start)
                ->where('learning_progress.completed_at', '<', $end);
            $courses->where('article_completions.completed_at', '>=', $start)
                ->where('article_completions.completed_at', '<', $end);
        }

        return $steps->unionAll($courses);
    }

    /** Title of a lesson is shown only while its article is published. */
    private function joinPublishedArticle(Builder $query, string $articleColumn): void
    {
        $query->leftJoin('articles', function ($join) use ($articleColumn): void {
            $join->on('articles.id', '=', $articleColumn)
                ->where('articles.status', '=', Article::STATUS_PUBLISHED)
                ->whereNull('articles.deleted_at');
        })->leftJoin('article_versions', 'article_versions.id', '=', 'articles.published_version_id');
    }

    /**
     * Instants for [start of `from`, start of the day after `to`) in Vietnam time, written with an
     * explicit offset so the comparison does not depend on the database session time zone.
     *
     * @return array{0: string, 1: string}
     */
    private function bounds(string $from, string $to): array
    {
        $start = Carbon::createFromFormat('!Y-m-d', $from, self::TIMEZONE)->utc();
        $end = Carbon::createFromFormat('!Y-m-d', $to, self::TIMEZONE)->addDay()->utc();

        return [$start->format('Y-m-d H:i:sP'), $end->format('Y-m-d H:i:sP')];
    }
}
