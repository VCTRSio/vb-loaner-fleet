<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Http\Controllers;

use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\Admin\AdminController;
use Vctrs\Plugins\VbLoanerFleet\Models\LoanerCheckout;

class LoanerCheckoutAdminController extends AdminController
{
    protected function model(): string
    {
        return LoanerCheckout::class;
    }

    protected function rules(): array
    {
        return [
            'notes' => ['sometimes', 'nullable', 'string'],
            'expected_return_at' => ['sometimes', 'nullable', 'date'],
            'customer_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'employee_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'service_advisor_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'ro_number' => ['sometimes', 'nullable', 'string', 'max:100'],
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
