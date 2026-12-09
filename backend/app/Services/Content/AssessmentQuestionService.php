<?php

namespace App\Services\Content;

use App\Models\AssessmentQuestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ASM-01: contributors write placement-test questions; admins manage every question.
 *
 * A contributor sees and changes only their own questions. A question is saved as a draft and
 * only published questions are used by the placement test.
 */
class AssessmentQuestionService
{
    public const MAX_LIST = 300;

    public function canWrite(User $user): bool
    {
        return $this->hasRole($user, ['contributor', 'admin']);
    }

    public function canManage(User $user, AssessmentQuestion $question): bool
    {
        return $this->hasRole($user, ['admin'])
            || ($question->author_id === $user->id && $this->hasRole($user, ['contributor']));
    }

    /**
     * @param  array{track?: string, status?: string, level?: string, q?: string}  $filters
     * @return Collection<int, AssessmentQuestion>
     */
    public function list(User $user, array $filters): Collection
    {
        $query = AssessmentQuestion::query()
            ->with(['options', 'author:id,name'])
            ->when(! $this->hasRole($user, ['admin']), fn (Builder $q) => $q->where('author_id', $user->id))
            ->when($filters['track'] ?? null, fn (Builder $q, string $track) => $q->where('track', $track))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['level'] ?? null, fn (Builder $q, string $level) => $q->where('level', $level))
            ->when($filters['q'] ?? null, function (Builder $q, string $text): void {
                $like = '%'.addcslashes($text, '%_\\').'%';
                $q->where(fn (Builder $inner) => $inner->where('prompt', 'ilike', $like)->orWhere('skill', 'ilike', $like));
            })
            ->orderByDesc('updated_at')
            ->orderBy('id');

        return $query->limit(self::MAX_LIST)->get();
    }

    /** @param  array<string, mixed>  $data */
    public function create(User $user, array $data): AssessmentQuestion
    {
        return DB::transaction(function () use ($user, $data): AssessmentQuestion {
            $question = new AssessmentQuestion($this->questionFields($data));
            $question->author_id = $user->id;
            $question->status = AssessmentQuestion::STATUS_DRAFT;
            $question->save();
            $this->replaceOptions($question, $data['options']);

            return $this->fresh($question);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(AssessmentQuestion $question, array $data): AssessmentQuestion
    {
        return DB::transaction(function () use ($question, $data): AssessmentQuestion {
            $question->fill($this->questionFields($data));
            $question->save();
            $this->replaceOptions($question, $data['options']);
            $question->touch(); // options changed even when the question text did not

            return $this->fresh($question);
        });
    }

    public function publish(AssessmentQuestion $question): AssessmentQuestion
    {
        $question->status = AssessmentQuestion::STATUS_PUBLISHED;
        $question->published_at ??= now();
        $question->save();

        return $this->fresh($question);
    }

    public function archive(AssessmentQuestion $question): AssessmentQuestion
    {
        $question->status = AssessmentQuestion::STATUS_ARCHIVED;
        $question->save();

        return $this->fresh($question);
    }

    public function delete(AssessmentQuestion $question): void
    {
        $question->delete();
    }

    /** @param  array<string, mixed>  $data */
    private function questionFields(array $data): array
    {
        return [
            'track' => $data['track'],
            'skill' => trim($data['skill']),
            'level' => $data['level'],
            'prompt' => trim($data['prompt']),
            'explanation' => isset($data['explanation']) && trim((string) $data['explanation']) !== '' ? trim($data['explanation']) : null,
        ];
    }

    /** @param  list<array{body: string, is_correct?: bool}>  $options */
    private function replaceOptions(AssessmentQuestion $question, array $options): void
    {
        $question->options()->delete();
        foreach (array_values($options) as $index => $option) {
            $question->options()->create([
                'position' => $index + 1,
                'body' => trim($option['body']),
                'is_correct' => (bool) ($option['is_correct'] ?? false),
            ]);
        }
    }

    private function fresh(AssessmentQuestion $question): AssessmentQuestion
    {
        return $question->fresh(['options', 'author:id,name']);
    }

    /** @param  list<string>  $roles */
    private function hasRole(User $user, array $roles): bool
    {
        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->whereIn('roles.name', $roles)
            ->exists();
    }
}
