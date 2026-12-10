<?php

namespace App\Http\Requests\Content;

use App\Services\Content\CareerOrientationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** CAR-01: the major and every answer so far; `option` null = "Mình chưa rõ". Open to guests. */
class CareerStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $service = app(CareerOrientationService::class);

        return [
            'major' => ['required', 'string', Rule::in($service->majorKeys())],
            'answers' => ['present', 'array', 'max:'.$service->data()['rules']['max_questions']],
            'answers.*.question_id' => ['required', 'string', 'max:20', 'distinct'],
            'answers.*.option' => ['present', 'nullable', 'integer', 'min:0', 'max:9'],
        ];
    }
}
