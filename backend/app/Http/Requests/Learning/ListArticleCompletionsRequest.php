<?php

namespace App\Http\Requests\Learning;

use App\Models\LearningRoadmap;
use App\Services\Learning\ArticleCompletionService;
use Illuminate\Foundation\Http\FormRequest;

/** ACT-BE-02: the caller's own completed courses, optionally only some of them. */
class ListArticleCompletionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewOwnActivity', LearningRoadmap::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'article_ids' => ['sometimes', 'array', 'max:'.ArticleCompletionService::MAX_IDS],
            'article_ids.*' => ['required', 'uuid'],
        ];
    }
}
