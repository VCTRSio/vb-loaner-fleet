<?php

namespace Vctrs\Plugins\VbLoanerFleet\Models;

use App\Plugins\PluginModel;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_type
 * @property string $tenant_id
 * @property string $vehicle_id
 * @property string|null $checkout_id
 * @property string $cost_type
 * @property string $amount
 * @property string|null $description
 * @property Carbon $occurred_at
 * @property string|null $created_by
 * @property Carbon $created_at
 */
class LoanerCostEntry extends PluginModel
{
    public const UPDATED_AT = null;

    protected $table = 'loaner_fleet_cost_entries';

    protected $casts = [
        'occurred_at' => 'datetime',
    ];
}
