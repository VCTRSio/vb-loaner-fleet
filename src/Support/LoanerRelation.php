<?php

declare(strict_types=1);

namespace Vctrs\Plugins\VbLoanerFleet\Support;

use App\Support\EntityRelation;
use App\Support\EntityType;

/**
 * Plugin-local vocabulary for App\Support\EntityReferenceService edges. Both halves
 * now ALIAS the core registries:
 *
 *  - relation VERBS  → App\Support\EntityRelation (promoted in Track-B S1)
 *  - entity TYPES    → App\Support\EntityType (the canonical type registry)
 *
 * Every aliased value is byte-identical to the string already stored in
 * entity_references, so aliasing is a no-op on disk — source cleanliness only.
 * Neither registry is a gate: link() validates against neither.
 *
 * CORRECTION (v1.1.3): the v1.1.2 note claiming "core has no registry for them"
 * was wrong — App\Support\EntityType existed all along and simply had no adopters.
 * The *_TARGET_TYPE constants are now aliased to it.
 *
 * CHECKOUT_SOURCE_TYPE stays a literal: plugin-owned source types are namespaced to
 * this plugin and have no core registry entry (EntityType catalogs the shared
 * cross-plugin nouns, not each plugin's own row types).
 */
final class LoanerRelation
{
    /** checkout → the holder (a customer or the employee who took the loaner). */
    public const CHECKED_OUT_TO = EntityRelation::CHECKED_OUT_TO;

    /** checkout → the service-advisor staff record that processed it. */
    public const ADVISED_BY = EntityRelation::ADVISED_BY;

    public const CHECKOUT_SOURCE_TYPE = 'vb-loaner-fleet.checkout';

    public const CUSTOMER_TARGET_TYPE = EntityType::CUSTOMER;

    public const STAFF_TARGET_TYPE = EntityType::STAFF_EMPLOYEE;
}
