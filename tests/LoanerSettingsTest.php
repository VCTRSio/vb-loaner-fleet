<?php

/**
 * Settings cascade — a per-tenant override of dailyMileageLimitDefault flows through
 * PluginSettings::resolve('vb-loaner-fleet') into the checkout-options read that the
 * ESM checkout view consumes (was the Inertia Loaner/Checkout `defaultMileageLimit`).
 */

use App\Plugins\PluginSettings;

require_once __DIR__.'/lf_bootstrap.php';

beforeEach(function () {
    lfInstallSignedAndBoot(lfBindTenant(pluginTestUser()->id));
});

it('reflects a per-tenant setOverride in the checkout-options read', function () {
    app(PluginSettings::class)->setOverride('vb-loaner-fleet', 'rooftop', PLUGIN_TEST_TENANT, [
        'dailyMileageLimitDefault' => 250,
    ]);

    $this->actingAs(pluginTestUser())
        ->getJson('/api/v1/loaner-fleet/checkout-options')
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('data.defaultMileageLimit', 250);
});

it('falls back to the manifest default (100) with no override', function () {
    $this->actingAs(pluginTestUser())
        ->getJson('/api/v1/loaner-fleet/checkout-options')
        ->assertOk()
        ->assertJsonPath('data.defaultMileageLimit', 100);
});
