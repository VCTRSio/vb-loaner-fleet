<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProcessCheckinRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'checkout_id' => 'required|uuid',
            'odometer_in' => 'required|integer|min:0',
            'fuel_level_in' => 'required|integer|min:0|max:8',
            'cleaning_status_in' => 'required|in:clean,dirty',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
