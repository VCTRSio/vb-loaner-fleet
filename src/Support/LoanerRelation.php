<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Support;

/**
 * Plugin-local relation vocabulary for App\Support\EntityReferenceService edges. Core
 * EntityRelation has no loaner-specific const and link() does not validate against it — keeping
 * this pass zero-core. Promotion into the shared vocabulary is a future touchpoint.
 */
final class LoanerRelation
{
    /** checkout → the holder (a customer or the employee who took the loaner). */
    public const CHECKED_OUT_TO = 'checked_out_to';

    /** checkout → the service-advisor staff record that processed it. */
    public const ADVISED_BY = 'advised_by';

    public const CHECKOUT_SOURCE_TYPE = 'vb-loaner-fleet.checkout';

    public const CUSTOMER_TARGET_TYPE = 'customer';

    public const STAFF_TARGET_TYPE = 'staff.employee';
}
