<?php

namespace App\Http\Requests;

use App\Services\QrStamper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDocumentRequest extends FormRequest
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
            'subject' => ['required', 'string', 'max:255'],
            'source' => ['required', 'string', 'max:255'],
            'received_on' => ['required', 'date'],
            'description' => ['nullable', 'string'],
            'case_file_id' => ['nullable', 'exists:case_files,id'],
            'new_case_file_file_no' => ['nullable', 'string', 'max:255', 'unique:case_files,file_no'],
            'new_case_file_subject' => ['nullable', 'required_with:new_case_file_file_no', 'string', 'max:255'],
            'new_case_file_concern_office_id' => ['nullable', 'exists:offices,id'],
            'qr_position' => ['nullable', Rule::in(QrStamper::POSITIONS)],
            'upload_id' => ['nullable', 'uuid'],
            'scan' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(config('tracking.max_upload_mb') * 1024)],
        ];
    }
}
