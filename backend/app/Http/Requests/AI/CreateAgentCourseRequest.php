<?php

namespace App\Http\Requests\AI;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class CreateAgentCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->status === 'active'
            && $this->user()->can('create', Article::class);
    }

    public function rules(): array
    {
        return [
            'topic' => ['required', 'string', 'min:3', 'max:200'],
            'max_videos' => ['sometimes', 'integer', 'between:2,20'],
            'playlist_id' => ['required_with:video_ids', 'nullable', 'string', 'regex:/^[A-Za-z0-9_-]{2,100}$/D'],
            'video_ids' => ['required_with:playlist_id', 'array', 'min:2', 'max:20'],
            'video_ids.*' => ['required', 'string', 'distinct', 'regex:/^[A-Za-z0-9_-]{11}$/D'],
            'category_id' => ['sometimes', 'nullable', 'uuid', 'exists:categories,id'],
        ];
    }
}
