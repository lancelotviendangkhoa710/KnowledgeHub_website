<?php

namespace App\Http\Requests\Content;

use Illuminate\Foundation\Http\FormRequest;

class UpdateArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $article = $this->route('article');
        if (!$article) {
            return false;
        }

        return $this->user() !== null && $this->user()->can('update', $article);
    }

    public function rules(): array
    {
        return [
            'cover_source_version' => ['nullable', 'uuid', \Illuminate\Validation\Rule::exists('article_versions', 'id')->where('article_id', $this->route('article')->id)],
            'cover_template' => 'nullable|in:sys,prog,data,career',
            'cover_image' => 'nullable|file|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:5120',
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'category_id' => 'nullable|uuid|exists:categories,id',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:50',
        ];
    }
}

