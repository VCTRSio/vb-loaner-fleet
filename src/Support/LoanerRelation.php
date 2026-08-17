<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Support;

use App\Support\EntityRelation;

/**
 * Plugin-local relation vocabulary for App\Support\EntityReferenceService edges.
 * The relation constants now ALIAS core App\Support\EntityRelation, which promoted
 * this vocabulary in Track-B S1. The promoted values are byte-identical to the
 * strings already stored in entity_references.relation, so aliasing is a no-op on
 * disk — source cleanliness only. link() still does not validate against the core
 * registry; this is a canonical vocabulary, not a gate.
 *
 * The *_TYPE constants stay plugin-local: they are entity-type identifiers, not
 * relations, and core has no registry for them.
 */
final class LoanerRelation
{
    /** checkout → the holder (a customer or the employee who took the loaner). */
    public const CHECKED_OUT_TO = EntityRelation::CHECKED_OUT_TO;

    /** checkout → the service-advisor staff record that processed it. */
    public const ADVISED_BY = EntityRelation::ADVISED_BY;

    public const CHECKOUT_SOURCE_TYPE = 'vb-loaner-fleet.checkout';

    public const CUSTOMER_TARGET_TYPE = 'customer';

    public const STAFF_TARGET_TYPE = 'staff.employee';
}
