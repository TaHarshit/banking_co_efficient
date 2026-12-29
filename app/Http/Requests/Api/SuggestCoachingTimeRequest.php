<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class SuggestCoachingTimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preferred_slots' => ['required', 'array', 'min:1', 'max:5'],
            'preferred_slots.*.date' => ['nullable', 'date'],
            'preferred_slots.*.window' => ['required', 'in:morning,afternoon,any,exact'],
            'preferred_slots.*.start_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'preferred_slots.required' => 'Please provide at least one alternative preferred slot.',
        ];
    }
}

