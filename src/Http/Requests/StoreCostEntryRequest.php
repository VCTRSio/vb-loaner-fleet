<?php

namespace Vctrs\Plugins\VbLoanerFleet\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCostEntryRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'checkout_id' => 'nullable|uuid',
            'cost_type' => 'required|in:fuel,cleaning,mileage_wear,repair,other',
            'amount' => 'required|numeric',
            'description' => 'nullable|string|max:2000',
            'occurred_at' => 'nullable|date',
        ];
    }
}
