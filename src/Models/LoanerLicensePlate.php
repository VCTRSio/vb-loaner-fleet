<?php

namespace Vctrs\Plugins\VbLoanerFleet\Models;

use App\Support\Concerns\BelongsToTenant;
use App\Support\Concerns\HasStringUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_type
 * @property string $tenant_id
 * @property string $state
 * @property string $tag_number
 * @property string|null $display_label
 * @property string|null $plate_type
 * @property string $status
 * @property string|null $assigned_staff_id
 * @property string|null $assigned_staff_name
 * @property string|null $reserved_checkout_id
 * @property Carbon|null $registration_expires_at
 * @property Carbon|null $issued_at
 * @property string|null $notes
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class LoanerLicensePlate extends Model
{
    use BelongsToTenant, HasStringUuid;

    protected $table = 'loaner_fleet_license_plates';

    protected $guarded = [];

    protected $casts = [
        'registration_expires_at' => 'datetime',
        'issued_at' => 'datetime',
    ];
}
