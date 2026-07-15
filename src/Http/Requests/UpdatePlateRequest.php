<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePlateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'state' => 'required|string|min:2|max:20',
            'tag_number' => 'required|string|min:1|max:40',
            'display_label' => 'nullable|string',
            'plate_type' => 'nullable|string',
            'registration_expires_at' => 'nullable|date',
            'issued_at' => 'nullable|date',
            'assigned_staff_id' => 'nullable|uuid',
            'status' => 'nullable|in:available,assigned_to_staff,reserved,retired',
            'notes' => 'nullable|string',
        ];
    }
}
