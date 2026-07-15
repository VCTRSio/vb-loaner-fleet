<?php

namespace Vctrs\Plugins\VbLoanerFleet\Models;

use App\Plugins\Concerns\AdminManageable;
use App\Plugins\Contracts\AdminManageableModel;
use App\Plugins\PluginModel;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_type
 * @property string $tenant_id
 * @property string|null $vin
 * @property string|null $license_plate
 * @property string $make
 * @property string $model
 * @property string $year
 * @property string|null $color
 * @property int $current_odometer
 * @property int $fuel_level
 * @property string $cleaning_status
 * @property string|null $loaner_bay
 * @property string $status
 * @property Carbon|null $registration_expires_at
 * @property Carbon|null $insurance_expires_at
 * @property string|null $notes
 * @property bool $is_active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string|null $active_license_plate_id
 * @property Carbon|null $deleted_at
 * @property string|null $deleted_by_id
 * @property string|null $delete_reason
 * @property Carbon|null $edited_at
 * @property string|null $edited_by_id
 * @property int $edit_count
 */
class LoanerVehicle extends PluginModel implements AdminManageableModel
{
    use AdminManageable;

    protected $table = 'loaner_fleet_vehicles';

    protected $casts = [
        'is_active' => 'boolean',
        'current_odometer' => 'integer',
        'fuel_level' => 'integer',
        'registration_expires_at' => 'datetime',
        'insurance_expires_at' => 'datetime',
    ];

    /** @return HasMany<LoanerCheckout, $this> */
    public function checkouts(): HasMany
    {
        return $this->hasMany(LoanerCheckout::class, 'vehicle_id');
    }
}
