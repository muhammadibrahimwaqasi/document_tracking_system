<?php

namespace App\Http\Requests;

use App\Models\Office;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOfficeRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(Office::TYPES)],
            'parent_id' => [
                'nullable',
                'exists:offices,id',
                Rule::notIn([$this->route('office')->id]),
            ],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
