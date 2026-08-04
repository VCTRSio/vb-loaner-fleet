<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCheckoutRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'vehicle_id' => 'required|uuid',
            'license_plate_id' => 'nullable|uuid',
            'checkout_type' => 'required|in:customer,employee',
            'customer_name' => 'nullable|required_if:checkout_type,customer|string|max:200',
            'customer_phone' => 'nullable|string|max:50',
            'customer_email' => 'nullable|email|max:200',
            'employee_name' => 'nullable|required_if:checkout_type,employee|string|max:200',
            'employee_id' => 'nullable|uuid',
            'service_advisor_name' => 'nullable|string|max:200',
            'service_advisor_id' => 'nullable|uuid',
            'ro_number' => 'nullable|string|max:100',
            'odometer_out' => 'required|integer|min:0',
            'fuel_level_out' => 'required|integer|min:0|max:8',
            'expected_return_at' => 'nullable|date',
            'daily_mileage_limit' => 'nullable|integer|min:1|max:1000',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
