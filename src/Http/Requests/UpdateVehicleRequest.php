<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVehicleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'license_plate' => 'sometimes|nullable|string|max:40',
            'make' => 'sometimes|string|max:100',
            'model' => 'sometimes|string|max:100',
            'year' => 'sometimes|string|max:10',
            'color' => 'sometimes|nullable|string|max:64',
            'current_odometer' => 'sometimes|integer|min:0',
            'fuel_level' => 'sometimes|integer|min:0|max:8',
            'cleaning_status' => 'sometimes|in:clean,needs_cleaning,in_cleaning',
            'status' => 'sometimes|in:available,checked_out,maintenance,flagged',
            'loaner_bay' => 'sometimes|nullable|string|max:64',
            'registration_expires_at' => 'sometimes|nullable|date',
            'insurance_expires_at' => 'sometimes|nullable|date',
            'notes' => 'sometimes|nullable|string|max:2000',
        ];
    }
}
