<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StoreCoachingRequest extends FormRequest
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
            'topic_id' => ['nullable', 'integer', 'exists:coaching_topics,id'],
            'topic_title' => ['required_without:topic_id', 'nullable', 'string', 'max:255'],
            'format' => ['nullable', 'in:one_to_one'],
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
            'topic_title.required_without' => 'Please select a coaching topic or enter a custom topic.',
            'format.in' => 'Only 1-to-1 coaching requests are supported.',
            'preferred_slots.required' => 'Please select at least one preferred date or time slot.',
            'preferred_slots.*.window.in' => 'Preferred window must be morning, afternoon, any, or exact.',
        ];
    }
}

