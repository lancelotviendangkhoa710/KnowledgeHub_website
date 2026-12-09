<?php

namespace App\Http\Requests\Content;

use App\Models\AssessmentQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** ASM-02: answers of one placement test. An unanswered question has `option_id` null. */
class SubmitPlacementTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'track' => ['required', 'string', Rule::in(array_keys(AssessmentQuestion::TRACKS))],
            'answers' => ['required', 'array', 'min:1', 'max:30'],
            'answers.*.question_id' => ['required', 'uuid', 'distinct'],
            'answers.*.option_id' => ['nullable', 'uuid'],
        ];
    }
}
