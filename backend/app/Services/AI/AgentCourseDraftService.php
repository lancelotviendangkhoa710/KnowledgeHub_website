<?php

namespace App\Services\AI;

use App\Jobs\ProcessAgentCourseDraft;
use App\Models\Article;
use App\Models\User;
use App\Services\Content\ArticleService;
use App\Services\Learning\CourseQuizService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AgentCourseDraftService
{
    public function __construct(
        private readonly AgentAiClient $ai,
        private readonly ArticleService $articles,
        private readonly CourseQuizService $quizzes,
    ) {}

    public function start(User $actor, array $input): array
    {
        $id = (string) Str::uuid();
        DB::table('agent_course_drafts')->insert([
            'id' => $id, 'author_id' => $actor->id, 'topic' => $input['topic'],
            'goal' => $input['goal'], 'level' => $input['level'], 'language' => $input['language'],
            'notes' => $input['notes'] ?? '', 'playlist_id' => $input['playlist_id'],
            'playlist_title' => $input['playlist_title'],
            'excluded_video_ids' => json_encode($input['excluded_video_ids'] ?? [], JSON_THROW_ON_ERROR),
            'status' => 'queued', 'phase' => 'scan', 'created_at' => now(), 'updated_at' => now(),
        ]);
        ProcessAgentCourseDraft::dispatch($id)->onQueue('agent-courses');
        return $this->show($actor, $id);
    }

    public function list(User $actor): array
    {
        return DB::table('agent_course_drafts')->where('author_id', $actor->id)
            ->orderByDesc('updated_at')->limit(30)
            ->get(['id', 'topic', 'playlist_title', 'status', 'phase', 'scanned_count', 'title', 'article_id', 'updated_at'])
            ->map(fn ($item) => (array) $item)->all();
    }

    public function show(User $actor, string $id): array
    {
        $draft = $this->owned($actor, $id);
        $data = (array) $draft;
        $data['questions'] = $this->decode($draft->questions);
        $data['excluded_video_ids'] = $this->decode($draft->excluded_video_ids);
        $data['issue_count'] = DB::table('agent_course_draft_videos')->where('draft_id', $id)
            ->where('available', false)->where('excluded', false)->count();
        $data['selected_count'] = DB::table('agent_course_draft_videos')->where('draft_id', $id)
            ->where('available', true)->where('excluded', false)->count();
        $data['total_duration_seconds'] = DB::table('agent_course_draft_videos')->where('draft_id', $id)
            ->where('available', true)->where('excluded', false)->sum('duration_seconds');
        $data['issues'] = DB::table('agent_course_draft_videos')->where('draft_id', $id)
            ->where('available', false)->where('excluded', false)->orderBy('position')
            ->get(['position', 'video_id', 'title'])->map(fn ($item) => (array) $item)->all();
        return $data;
    }

    public function videos(User $actor, string $id, int $page): array
    {
        $this->owned($actor, $id);
        return DB::table('agent_course_draft_videos')->where('draft_id', $id)->orderBy('position')
            ->forPage($page, 50)->get(['position', 'video_id', 'title', 'available', 'excluded'])
            ->map(fn ($item) => (array) $item)->all();
    }

    public function update(User $actor, string $id, array $input): array
    {
        $draft = $this->owned($actor, $id);
        abort_if($draft->status === 'published' || in_array($draft->status, ['queued', 'processing'], true), 409);
        $restart = array_key_exists('notes', $input) || array_key_exists('excluded_video_ids', $input);
        if ($restart) {
            $excluded = $input['excluded_video_ids'] ?? $this->decode($draft->excluded_video_ids);
            abort_unless(count($excluded) === count(array_unique($excluded)), 422);
            DB::transaction(function () use ($draft, $input, $excluded): void {
                DB::table('agent_course_draft_videos')->where('draft_id', $draft->id)->update(['excluded' => false]);
                if ($excluded !== []) {
                    DB::table('agent_course_draft_videos')->where('draft_id', $draft->id)
                        ->whereIn('video_id', $excluded)->update(['excluded' => true]);
                }
                DB::table('agent_course_drafts')->where('id', $draft->id)->update([
                    'notes' => array_key_exists('notes', $input) ? ($input['notes'] ?? '') : $draft->notes,
                    'excluded_video_ids' => json_encode($excluded, JSON_THROW_ON_ERROR),
                    'phase' => 'summarize', 'summary_cursor' => 0, 'summaries' => '[]',
                    'title' => null, 'summary' => null, 'questions' => null,
                    'error_code' => null, 'status' => 'queued', 'updated_at' => now(),
                ]);
            });
            ProcessAgentCourseDraft::dispatch($id)->onQueue('agent-courses');
        } else {
            abort_unless($draft->status === 'ready', 409);
            $updates = [];
            foreach (['title', 'summary'] as $key) {
                if (array_key_exists($key, $input)) {
                    $updates[$key] = $input[$key];
                }
            }
            if (array_key_exists('questions', $input)) {
                $updates['questions'] = json_encode($this->quizzes->validateQuestions($input['questions']), JSON_THROW_ON_ERROR);
            }
            abort_if($updates === [], 422);
            $updates['updated_at'] = now();
            DB::table('agent_course_drafts')->where('id', $id)->update($updates);
        }
        return $this->show($actor, $id);
    }

    public function retry(User $actor, string $id): array
    {
        $draft = $this->owned($actor, $id);
        $stale = in_array($draft->status, ['queued', 'processing'], true)
            && \Illuminate\Support\Carbon::parse($draft->updated_at)->lt(now()->subMinutes(5));
        abort_unless($draft->status === 'failed' || $stale, 409);
        DB::table('agent_course_drafts')->where('id', $id)->update([
            'status' => 'queued', 'error_code' => null, 'processing_token' => null,
            'lease_until' => null, 'updated_at' => now(),
        ]);
        ProcessAgentCourseDraft::dispatch($id)->onQueue('agent-courses');
        return $this->show($actor, $id);
    }

    public function rescan(User $actor, string $id): array
    {
        $draft = $this->owned($actor, $id);
        abort_if(in_array($draft->status, ['queued', 'processing', 'published'], true), 409);
        DB::transaction(function () use ($id): void {
            DB::table('agent_course_draft_videos')->where('draft_id', $id)->delete();
            DB::table('agent_course_drafts')->where('id', $id)->update([
                'status' => 'queued', 'phase' => 'scan', 'page_token' => null,
                'scanned_count' => 0, 'summary_cursor' => 0, 'summaries' => '[]',
                'title' => null, 'summary' => null, 'questions' => null,
                'error_code' => null, 'updated_at' => now(),
            ]);
        });
        ProcessAgentCourseDraft::dispatch($id)->onQueue('agent-courses');
        return $this->show($actor, $id);
    }

    public function process(string $id): void
    {
        $token = (string) Str::uuid();
        $claimed = DB::table('agent_course_drafts')->where('id', $id)
            ->whereIn('status', ['queued', 'processing'])
            ->where(fn ($query) => $query->whereNull('lease_until')->orWhere('lease_until', '<', now()))
            ->update(['status' => 'processing', 'processing_token' => $token,
                'lease_until' => now()->addMinutes(2), 'updated_at' => now()]);
        if ($claimed === 0) {
            return;
        }
        $draft = DB::table('agent_course_drafts')->where('id', $id)->first();
        match ($draft->phase) {
            'scan' => $this->scan($draft),
            'summarize' => $this->summarize($draft),
            'reduce' => $this->reduce($draft),
            'finalize' => $this->finalize($draft),
        };
        DB::table('agent_course_drafts')->where('id', $id)->where('processing_token', $token)
            ->update(['processing_token' => null, 'lease_until' => null]);
        $status = DB::table('agent_course_drafts')->where('id', $id)->value('status');
        if ($status === 'processing') {
            ProcessAgentCourseDraft::dispatch($id)->onQueue('agent-courses');
        }
    }

    public function fail(string $id): void
    {
        DB::table('agent_course_drafts')->where('id', $id)->whereIn('status', ['queued', 'processing'])
            ->update(['status' => 'failed', 'error_code' => 'processing_failed',
                'processing_token' => null, 'lease_until' => null, 'updated_at' => now()]);
    }

    private function scan(object $draft): void
    {
        $page = $this->ai->post('/v1/agents/course/page', [
            'playlist_id' => $draft->playlist_id, 'page_token' => $draft->page_token,
        ]);
        $videos = $page['videos'] ?? null;
        if (! is_array($videos) || count($videos) > 50
            || (count($videos) === 0 && ! empty($page['next_page_token']))
            || (! empty($page['next_page_token']) && $page['next_page_token'] === $draft->page_token)) {
            throw new \UnexpectedValueException('Invalid YouTube page.');
        }
        $excluded = $this->decode($draft->excluded_video_ids);
        DB::transaction(function () use ($draft, $page, $videos, $excluded): void {
            foreach ($videos as $index => $video) {
                $id = $video['video_id'] ?? null;
                if (! is_string($id) || ! preg_match('/^[A-Za-z0-9_-]{11}$/D', $id)) {
                    throw new \UnexpectedValueException('Invalid YouTube video.');
                }
                DB::table('agent_course_draft_videos')->insertOrIgnore([
                    'id' => (string) Str::uuid(), 'draft_id' => $draft->id,
                    'position' => $draft->scanned_count + $index + 1,
                    'video_id' => $id, 'title' => mb_substr((string) ($video['title'] ?? ''), 0, 200),
                    'description' => mb_substr((string) ($video['description'] ?? ''), 0, 500),
                    'duration_seconds' => max(0, (int) ($video['duration_seconds'] ?? 0)),
                    'available' => (bool) ($video['available'] ?? false),
                    'excluded' => in_array($id, $excluded, true),
                ]);
            }
            $next = $page['next_page_token'] ?? null;
            DB::table('agent_course_drafts')->where('id', $draft->id)->update([
                'page_token' => $next, 'scanned_count' => $draft->scanned_count + count($videos),
                'phase' => $next ? 'scan' : 'summarize', 'updated_at' => now(),
            ]);
        });
    }

    private function summarize(object $draft): void
    {
        $videos = DB::table('agent_course_draft_videos')->where('draft_id', $draft->id)
            ->where('available', true)->where('excluded', false)
            ->where('position', '>', $draft->summary_cursor)->orderBy('position')->limit(30)->get();
        if ($videos->isEmpty()) {
            $summaries = $this->decode($draft->summaries);
            DB::table('agent_course_drafts')->where('id', $draft->id)->update([
                'phase' => count($summaries) > 20 ? 'reduce' : 'finalize', 'updated_at' => now(),
            ]);
            return;
        }
        $result = $this->ai->post('/v1/agents/course/summarize-batch', [
            ...$this->criteria($draft), 'notes' => $draft->notes,
            'videos' => $videos->map(fn ($video) => [
                'video_id' => $video->video_id, 'title' => $video->title,
                'description' => $video->description,
            ])->all(),
        ]);
        if (empty($result['sufficient_evidence']) || ! is_string($result['summary'] ?? null)) {
            $this->needsInput($draft->id);
            return;
        }
        $summaries = $this->decode($draft->summaries);
        $summaries[] = mb_substr($result['summary'], 0, 800);
        DB::table('agent_course_drafts')->where('id', $draft->id)->update([
            'summary_cursor' => $videos->last()->position,
            'summaries' => json_encode($summaries, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
    }

    private function reduce(object $draft): void
    {
        $summaries = $this->decode($draft->summaries);
        if (count($summaries) <= 20) {
            DB::table('agent_course_drafts')->where('id', $draft->id)->update(['phase' => 'finalize']);
            return;
        }
        $result = $this->ai->post('/v1/agents/course/reduce', [
            'summaries' => array_slice($summaries, 0, 20), 'language' => $draft->language,
        ]);
        if (! is_string($result['summary'] ?? null)) {
            throw new \UnexpectedValueException('Invalid course summary.');
        }
        $remaining = [mb_substr($result['summary'], 0, 800), ...array_slice($summaries, 20)];
        DB::table('agent_course_drafts')->where('id', $draft->id)->update([
            'summaries' => json_encode($remaining, JSON_THROW_ON_ERROR), 'updated_at' => now(),
        ]);
    }

    private function finalize(object $draft): void
    {
        $summaries = $this->decode($draft->summaries);
        if ($summaries === []) {
            $this->needsInput($draft->id);
            return;
        }
        $result = $this->ai->post('/v1/agents/course/finalize', [
            ...$this->criteria($draft), 'summaries' => $summaries,
            'playlist_title' => $draft->playlist_title, 'notes' => $draft->notes,
        ]);
        if (empty($result['sufficient_evidence'])) {
            $this->needsInput($draft->id);
            return;
        }
        $questions = $this->quizzes->validateQuestions($result['questions'] ?? []);
        $title = $this->safeText($result['title'] ?? null, 200);
        $summary = $this->safeText($result['summary'] ?? null, 2000);
        if ($title === null || $summary === null) {
            throw new \UnexpectedValueException('Invalid course draft.');
        }
        DB::table('agent_course_drafts')->where('id', $draft->id)->update([
            'title' => $title, 'summary' => $summary,
            'questions' => json_encode($questions, JSON_THROW_ON_ERROR),
            'status' => 'ready', 'error_code' => null, 'updated_at' => now(),
        ]);
    }

    public function publish(User $actor, string $id): array
    {
        return DB::transaction(function () use ($actor, $id): array {
            $draft = DB::table('agent_course_drafts')->where('id', $id)->where('author_id', $actor->id)
                ->lockForUpdate()->first();
            abort_if($draft === null, 404);
            if ($draft->status === 'published' && $draft->article_id) {
                $article = Article::findOrFail($draft->article_id);
                return ['id' => $article->id, 'slug' => $article->slug, 'status' => $article->status];
            }
            abort_unless($draft->status === 'ready', 409);
            abort_if(DB::table('agent_course_draft_videos')->where('draft_id', $id)
                ->where('available', false)->where('excluded', false)->exists(), 409,
                'Resolve unavailable videos before publishing.');
            $videos = DB::table('agent_course_draft_videos')->where('draft_id', $id)
                ->where('available', true)->where('excluded', false)->orderBy('position')->get();
            abort_if($videos->isEmpty(), 422);
            $actor->refresh();
            abort_unless(! $actor->trashed() && $actor->status === 'active', 403);
            Gate::forUser($actor)->authorize('create', Article::class);
            $title = $this->safeText($draft->title, 200);
            $summary = $this->safeText($draft->summary, 2000);
            abort_if($title === null || $summary === null, 422);
            $questions = $this->quizzes->validateQuestions($this->decode($draft->questions));
            $content = $summary."\n\nLưu ý: Phần giới thiệu dựa trên thông tin YouTube và ghi chú của người tạo, chưa xác minh từ nội dung từng video."
                ."\n\nNguồn playlist: [".$this->safeText($draft->playlist_title, 200)
                ."](https://www.youtube.com/playlist?list={$draft->playlist_id})";
            $article = $this->articles->create([
                'title' => $title, 'content' => $content,
                'slug' => Str::slug($title) ?: 'course-'.Str::uuid(),
            ], $actor);
            $rows = [];
            foreach ($videos as $index => $video) {
                $rows[] = ['id' => (string) Str::uuid(), 'article_id' => $article->id,
                    'position' => $index + 1, 'video_id' => $video->video_id,
                    'title' => $this->safeText($video->title, 200) ?? 'Video '.($index + 1),
                    'duration_seconds' => $video->duration_seconds];
                if (count($rows) === 100) {
                    DB::table('course_video_items')->insert($rows);
                    $rows = [];
                }
            }
            if ($rows !== []) {
                DB::table('course_video_items')->insert($rows);
            }
            $this->quizzes->save($article, $actor, $questions);
            $this->quizzes->publish($article);
            $published = $this->articles->publish($article);
            DB::table('agent_course_drafts')->where('id', $id)->update([
                'status' => 'published', 'article_id' => $article->id, 'updated_at' => now(),
            ]);
            return ['id' => $published->id, 'slug' => $published->slug, 'status' => $published->status];
        });
    }

    private function needsInput(string $id): void
    {
        DB::table('agent_course_drafts')->where('id', $id)->update([
            'status' => 'needs_input', 'error_code' => 'insufficient_evidence', 'updated_at' => now(),
        ]);
    }

    private function criteria(object $draft): array
    {
        return ['topic' => $draft->topic, 'goal' => $draft->goal,
            'level' => $draft->level, 'language' => $draft->language];
    }

    private function owned(User $actor, string $id): object
    {
        $draft = DB::table('agent_course_drafts')->where('id', $id)->where('author_id', $actor->id)->first();
        abort_if($draft === null, 404);
        return $draft;
    }

    private function decode(?string $value): array
    {
        return is_string($value) ? (json_decode($value, true) ?: []) : [];
    }

    private function safeText(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $text = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags($value)) ?? '');
        $text = preg_replace('~https?://\S+~iu', '', $text) ?? '';
        $text = str_replace(['\\', '[', ']', '(', ')', '<', '>', '@', '#', '*', '_', '`'], ' ', $text);
        return $text !== '' && mb_strlen($text) <= $max ? $text : null;
    }
}
