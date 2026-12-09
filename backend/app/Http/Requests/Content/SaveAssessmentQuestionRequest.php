<?php

namespace App\Http\Requests\Content;

use App\Models\AssessmentQuestion;
use App\Services\Content\AssessmentQuestionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** ASM-01: create or edit a placement-test question (contributor or admin). */
class SaveAssessmentQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(AssessmentQuestionService::class)->canWrite($user);
    }

    public function rules(): array
    {
        return [
            'track' => ['required', 'string', Rule::in(array_keys(AssessmentQuestion::TRACKS))],
            'skill' => ['required', 'string', 'min:2', 'max:80'],
            'level' => ['required', 'string', Rule::in(AssessmentQuestion::LEVELS)],
            'prompt' => ['required', 'string', 'min:5', 'max:1000'],
            'explanation' => ['nullable', 'string', 'max:2000'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*.body' => ['required', 'string', 'max:300'],
            'options.*.is_correct' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $options = $this->input('options');
            // Malformed options (e.g. an array body) already failed the base rules; casting them would 500.
            if (! is_array($options) || $validator->errors()->has('options.*')) {
                return;
            }
            $correct = count(array_filter($options, fn ($option) => is_array($option) && filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN)));
            if ($correct !== 1) {
                $validator->errors()->add('options', 'Chọn đúng một đáp án đúng.');
            }
            $bodies = array_map(fn ($option) => is_array($option) ? mb_strtolower(trim((string) ($option['body'] ?? ''))) : '', $options);
            if (count($bodies) !== count(array_unique($bodies))) {
                $validator->errors()->add('options', 'Các đáp án không được trùng nhau.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'options.min' => 'Cần ít nhất 2 đáp án.',
            'options.max' => 'Tối đa 6 đáp án.',
            'options.*.body.required' => 'Đáp án không được để trống.',
        ];
    }
}
