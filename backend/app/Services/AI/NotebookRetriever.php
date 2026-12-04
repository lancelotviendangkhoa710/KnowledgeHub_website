<?php

namespace App\Services\AI;

use App\Models\NotebookDocumentChunk;
use Illuminate\Support\Collection;

class NotebookRetriever
{
    public function retrieve(Collection $documents, array $queries): Collection
    {
        $rankings = [];
        foreach (array_slice($queries, 0, 6) as $query) {
            $vector = $query['embedding'] ?? [];
            if (! is_array($vector) || count($vector) !== 384 || count(array_filter($vector, fn ($value) => is_numeric($value) && is_finite((float) $value))) !== 384) {
                abort(502, 'Dịch vụ tìm kiếm trả dữ liệu không hợp lệ.');
            }
            $value = '['.implode(',', $vector).']';
            $terms = array_values(array_filter(array_map(fn ($term) => trim(preg_replace('/[^\p{L}\p{N} ()-]/u', '', (string) $term)), array_slice($query['terms'] ?? [], 0, 5))));
            $merged = collect();
            $heads = collect();
            foreach ($documents as $document) {
                $base = NotebookDocumentChunk::query()->where('document_id', $document->id);
                $semantic = (clone $base)->orderByRaw('embedding OPERATOR(extensions.<=>) ?::extensions.vector', [$value])->limit(24)->get();
                $lists = [$semantic];
                if ($terms) {
                    $matches = array_map(fn ($term) => preg_match('/^\(\d+\)$/', $term) ? 'content LIKE ?' : "to_tsvector('english', content) @@ plainto_tsquery('english', ?)", $terms);
                    $patterns = array_map(fn ($term) => preg_match('/^\(\d+\)$/', $term) ? '%'.$term.'%' : $term, $terms);
                    $counts = (clone $base)->selectRaw(implode(', ', array_map(fn ($match, $i) => "COUNT(*) FILTER (WHERE $match) AS n$i", $matches, array_keys($matches))), $patterns)->first();
                    $weights = array_map(fn ($i) => log(1 + max(1, (int) $document->chunk_count) / (1 + (int) $counts->getAttribute('n'.$i))), array_keys($matches));
                    $score = implode(' + ', array_map(fn ($match, $i) => 'CASE WHEN '.$match.' THEN '.(float) $weights[$i].' ELSE 0 END', $matches, array_keys($matches)));
                    $lists[] = (clone $base)->select('*')->selectRaw("($score) AS keyword_score", $patterns)
                        ->whereRaw("($score) > 0", $patterns)->orderByDesc('keyword_score')->orderBy('position')->limit(16)->get();
                }
                foreach ($lists as $list) {
                    if ($list->isNotEmpty()) $heads->put($list->first()->id, $list->first());
                    foreach ($list as $rank => $chunk) {
                        $existing = $merged->get($chunk->id);
                        $chunk->similarity = ($existing?->similarity ?? 0) + 1 / (20 + $rank);
                        $merged->put($chunk->id, $chunk);
                    }
                }
            }
            $best = $merged->groupBy('document_id')->map(fn ($items) => $items->sortByDesc('similarity')->first())->sortByDesc('similarity');
            $front = $heads->concat($best)->unique('id');
            $rankings[] = $front->concat($merged->sortByDesc('similarity')->reject(fn ($chunk) => $front->contains('id', $chunk->id)))->values();
        }
        // Reserve evidence for every subquestion before filling the remaining slots.
        $selected = collect();
        for ($rank = 0; $rank < 24 && $selected->count() < 16; $rank++) {
            foreach ($rankings as $ranking) {
                if (isset($ranking[$rank])) $selected->put($ranking[$rank]->id, $ranking[$rank]);
                if ($selected->count() >= 16) break;
            }
        }
        $primary = $selected->values()->take(8);
        $context = $primary->keyBy('id');
        foreach ($primary as $chunk) {
            $neighbor = NotebookDocumentChunk::query()->where('document_id', $chunk->document_id)->where('page', $chunk->page)
                ->whereIn('position', [$chunk->position - 1, $chunk->position + 1])
                ->whereNotIn('id', $context->keys())->orderByDesc('position')->first();
            if ($neighbor) $context->put($neighbor->id, $neighbor);
        }
        foreach ($selected as $chunk) {
            if ($context->count() >= 16) break;
            $context->put($chunk->id, $chunk);
        }
        return $context->values();
    }
}
