<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'document_type' => 'required|in:registration,insurance,other',
            'document_name' => 'nullable|string|max:255',
            'expires_at' => 'nullable|date',
        ];
    }
}
