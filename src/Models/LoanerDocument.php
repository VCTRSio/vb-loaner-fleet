<?php

namespace Vctrs\Plugins\VbLoanerFleet\Models;

use App\Plugins\PluginModel;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_type
 * @property string $tenant_id
 * @property string $vehicle_id
 * @property string $document_type
 * @property string|null $document_name
 * @property string|null $vault_document_id
 * @property Carbon|null $expires_at
 * @property Carbon|null $expiry_alert_sent_at
 * @property string|null $uploaded_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class LoanerDocument extends PluginModel
{
    protected $table = 'loaner_fleet_documents';

    protected $casts = [
        'expires_at' => 'datetime',
        'expiry_alert_sent_at' => 'datetime',
    ];
}
