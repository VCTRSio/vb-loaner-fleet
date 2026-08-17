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

it('keeps the entity-type constants plugin-local (core has no registry for them)', function () {
    expect(LoanerRelation::CHECKOUT_SOURCE_TYPE)->toBe('vb-loaner-fleet.checkout')
        ->and(LoanerRelation::CUSTOMER_TARGET_TYPE)->toBe('customer')
        ->and(LoanerRelation::STAFF_TARGET_TYPE)->toBe('staff.employee');
});
