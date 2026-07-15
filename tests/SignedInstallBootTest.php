<?php

declare(strict_types=1);

/**
 * THE proof: the shipping vb-loaner-fleet plugin, packaged and SIGNED with the real
 * VCTRS first-party key, installs into the app, boots its server code, serves an
 * enveloped JSON route over HTTP, and creates its schema (all six tables).
 *
 * This is the exact regression the vb-native spike caught (uploaded server-code
 * plugins that never boot in a web request → routes 404). The plugin tree is
 * mounted read-only at env LF_SRC; the keypair comes from env LF_PRIV / LF_PUB —
 * never hardcoded, never committed.
 */

use App\Models\Plugin;
use App\Plugins\PluginManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/lf_bootstrap.php';

afterEach(function () {
    File::deleteDirectory(storage_path('app/plugins/vb-loaner-fleet'));
});

it('installs the signed vb-loaner-fleet, boots it, serves an enveloped route, and creates its six tables', function () {
    // Guard: the real key material must be present (harness passes it via env).
    expect(getenv('LF_PRIV'))->not->toBeFalse();
    expect(is_dir(lfSrc()))->toBeTrue();

    $user = pluginTestUser();
    $ctx = lfBindTenant($user->id);

    // Signed install → refresh → explicit migrate (core-gap workaround) → boot.
    lfInstallSignedAndBoot($ctx);

    // The installer persisted the first-party trust tier from the signature.
    expect(Plugin::where('slug', 'vb-loaner-fleet')->value('trust'))->toBe('signed_first_party');

    // The plugin's server code actually executed (register() ran).
    expect(app(PluginManager::class)->serverCodeRan('vb-loaner-fleet'))->toBeTrue();

    // Migrations ran: all six loaner_fleet tables exist.
    foreach ([
        'loaner_fleet_vehicles', 'loaner_fleet_license_plates', 'loaner_fleet_checkouts',
        'loaner_fleet_cost_entries', 'loaner_fleet_documents', 'loaner_fleet_settings',
    ] as $t) {
        expect(Schema::hasTable($t))->toBeTrue("missing table {$t}");
    }

    // A session-authed enveloped read route resolves (200 + {status:success}),
    // proving src/routes.php loaded — NOT the 404 the vb-native spike caught.
    $this->actingAs($user)
        ->getJson('/api/v1/loaner-fleet/fleet')
        ->assertOk()
        ->assertJsonPath('status', 'success');
});
