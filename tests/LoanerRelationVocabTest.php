<?php

declare(strict_types=1);

/**
 * Relation-vocabulary guard.
 *
 * LoanerRelation's relation constants ALIAS core App\Support\EntityRelation (Track-B S1
 * promoted this vocabulary). The literal assertions below are the ones that matter: they
 * pin the WIRE values written to entity_references.relation, so the alias can never
 * silently rewrite stored edges if core's constant values are ever changed. The
 * identity assertions document that the alias is in place.
 *
 * EntityReferenceService::link() does NOT validate against the registry, so nothing at
 * runtime enforces this — the guard is the enforcement.
 */

use App\Support\EntityRelation;
use App\Support\EntityType;
use Vctrs\Plugins\VbLoanerFleet\Support\LoanerRelation;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

it('pins the on-disk relation strings the plugin writes', function () {
    expect(LoanerRelation::CHECKED_OUT_TO)->toBe('checked_out_to')
        ->and(LoanerRelation::ADVISED_BY)->toBe('advised_by');
});

it('aliases the core EntityRelation vocabulary', function () {
    expect(LoanerRelation::CHECKED_OUT_TO)->toBe(EntityRelation::CHECKED_OUT_TO)
        ->and(LoanerRelation::ADVISED_BY)->toBe(EntityRelation::ADVISED_BY);
});

it('uses relations core recognises as valid', function () {
    expect(EntityRelation::isValid(LoanerRelation::CHECKED_OUT_TO))->toBeTrue()
        ->and(EntityRelation::isValid(LoanerRelation::ADVISED_BY))->toBeTrue();
});

it('pins the on-disk entity-type strings the plugin writes', function () {
    expect(LoanerRelation::CHECKOUT_SOURCE_TYPE)->toBe('vb-loaner-fleet.checkout')
        ->and(LoanerRelation::CUSTOMER_TARGET_TYPE)->toBe('customer')
        ->and(LoanerRelation::STAFF_TARGET_TYPE)->toBe('staff.employee');
});

it('aliases the core EntityType registry for its target types', function () {
    expect(LoanerRelation::CUSTOMER_TARGET_TYPE)->toBe(EntityType::CUSTOMER)
        ->and(LoanerRelation::STAFF_TARGET_TYPE)->toBe(EntityType::STAFF_EMPLOYEE)
        ->and(EntityType::isValid(LoanerRelation::CUSTOMER_TARGET_TYPE))->toBeTrue()
        ->and(EntityType::isValid(LoanerRelation::STAFF_TARGET_TYPE))->toBeTrue();
});

it('keeps the plugin-owned source type out of the core registry', function () {
    // Source types are namespaced to this plugin; EntityType catalogs only the
    // shared cross-plugin nouns, so this one is correctly absent.
    expect(EntityType::isValid(LoanerRelation::CHECKOUT_SOURCE_TYPE))->toBeFalse();
});
