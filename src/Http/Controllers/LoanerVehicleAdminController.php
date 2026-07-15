<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\Admin\AdminController;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerVehicle;

class LoanerVehicleAdminController extends AdminController
{
    protected function model(): string
    {
        return LoanerVehicle::class;
    }

    protected function rules(): array
    {
        return [
            'notes' => ['sometimes', 'nullable', 'string'],
            'cleaning_status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'loaner_bay' => ['sometimes', 'nullable', 'string', 'max:50'],
            'current_odometer' => ['sometimes', 'integer'],
            'fuel_level' => ['sometimes', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function permission(): string
    {
        return 'loaner.admin.manage.rooftop';
    }

    protected function procedurePrefix(): string
    {
        return 'loaner-fleet';
    }
}
