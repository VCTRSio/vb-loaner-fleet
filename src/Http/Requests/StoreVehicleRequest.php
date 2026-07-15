<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVehicleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'vin' => 'nullable|string|max:64',
            'license_plate' => 'nullable|string|max:40',
            'make' => 'required|string|max:100',
            'model' => 'required|string|max:100',
            'year' => 'required|string|size:4',
            'color' => 'nullable|string|max:64',
            'current_odometer' => 'nullable|integer|min:0',
            'fuel_level' => 'nullable|integer|min:0|max:8',
            'loaner_bay' => 'nullable|string|max:64',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
