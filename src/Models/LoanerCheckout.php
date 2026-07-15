<?php

namespace Vctrs\Plugins\VbLoanerFleet\Models;

use App\Plugins\Concerns\AdminManageable;
use App\Plugins\Contracts\AdminManageableModel;
use App\Plugins\PluginModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_type
 * @property string $tenant_id
 * @property string $vehicle_id
 * @property string $checkout_type
 * @property string|null $customer_id
 * @property string|null $customer_name
 * @property string|null $customer_phone
 * @property string|null $customer_email
 * @property string|null $employee_id
 * @property string|null $employee_name
 * @property string|null $service_advisor_id
 * @property string|null $service_advisor_name
 * @property string|null $ro_number
 * @property int $odometer_out
 * @property int|null $odometer_in
 * @property int $fuel_level_out
 * @property int|null $fuel_level_in
 * @property string|null $cleaning_status_in
 * @property Carbon $checked_out_at
 * @property Carbon|null $expected_return_at
 * @property Carbon|null $checked_in_at
 * @property int|null $miles_driven
 * @property int $daily_mileage_limit
 * @property bool $mileage_exceeded
 * @property string $status
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string|null $license_plate_id
 * @property string|null $license_plate_label
 * @property string|null $license_plate_state
 * @property string|null $license_plate_tag_number
 * @property Carbon|null $deleted_at
 * @property string|null $deleted_by_id
 * @property string|null $delete_reason
 * @property Carbon|null $edited_at
 * @property string|null $edited_by_id
 * @property int $edit_count
 */
class LoanerCheckout extends PluginModel implements AdminManageableModel
{
    use AdminManageable;

    protected $table = 'loaner_fleet_checkouts';

    protected $casts = [
        'odometer_out' => 'integer',
        'odometer_in' => 'integer',
        'fuel_level_out' => 'integer',
        'fuel_level_in' => 'integer',
        'miles_driven' => 'integer',
        'daily_mileage_limit' => 'integer',
        'mileage_exceeded' => 'boolean',
        'checked_out_at' => 'datetime',
        'expected_return_at' => 'datetime',
        'checked_in_at' => 'datetime',
    ];

    /** @return BelongsTo<LoanerVehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(LoanerVehicle::class, 'vehicle_id');
    }
}
