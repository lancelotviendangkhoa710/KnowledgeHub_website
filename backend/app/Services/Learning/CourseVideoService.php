<?php

namespace App\Services\Learning;

use App\Models\Article;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CourseVideoService
{
    public function replace(Article $article, array $videos): void
    {
        DB::transaction(function () use ($article, $videos): void {
            Article::query()->whereKey($article->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('course_video_items')->where('article_id', $article->id)
                ->orderBy('position')->get()->groupBy('video_id');
            $rows = [];
            foreach ($videos as $index => $video) {
                $prior = $existing->get($video['video_id'])?->shift();
                $rows[] = [
                    'id' => $prior?->id ?? (string) Str::uuid(),
                    'article_id' => $article->id,
                    'position' => $index + 1,
                    'video_id' => $video['video_id'],
                    'title' => $video['title'],
                    'duration_seconds' => $prior?->duration_seconds ?? 0,
                ];
            }
            DB::table('course_video_items')->where('article_id', $article->id)->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('course_video_items')->insert($chunk);
            }
            $article->touch();
        });
    }
}
