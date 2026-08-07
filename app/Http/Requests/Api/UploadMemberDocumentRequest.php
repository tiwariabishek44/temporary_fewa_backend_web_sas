<?php

namespace App\Http\Requests\Api;

use App\Models\DocumentType;
use Illuminate\Validation\Rule;

class UploadMemberDocumentRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'document_type_code' => ['required', 'string', Rule::exists('document_types', 'code')->where('is_active', true)],
            'file' => ['required', 'file'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $type = DocumentType::query()->where('code', $this->input('document_type_code'))->first();

            if (! $type || ! $this->file('file')) {
                return;
            }

            if ($type->allowed_mime && ! in_array($this->file('file')->getMimeType(), $type->allowed_mime, true)) {
                $validator->errors()->add('file', __('Invalid file type.'));
            }

            if ($type->max_size_kb && $this->file('file')->getSize() > ($type->max_size_kb * 1024)) {
                $validator->errors()->add('file', __('File size exceeds limit.'));
            }
        });
    }
}
