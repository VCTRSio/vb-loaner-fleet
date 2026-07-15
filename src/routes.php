<?php

use Illuminate\Support\Facades\Route;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\ActiveCheckoutsController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\CheckinController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\CheckoutController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\CostEntryController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\CostReportController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\DocumentController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\FleetController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\HistoryController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\IntegrationController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\LoanerCheckoutAdminController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\LoanerVehicleAdminController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\PlateController;
use Vctrs\Plugins\VbLoanerFleet\Http\Controllers\VehicleController;

// ── Session-authed /api/v1/loaner-fleet/* (extracted-plugin browser surface) ──────
// Every response is the canonical ApiResponse envelope so the @vctrs/plugin-ui client
// kit can consume it. The retired Inertia surface (Loaner/{Index,Checkout,History,
// Plates}) is served by the ESM module UI as internal views over these reads.
Route::middleware(['web', 'session-api'])
    ->prefix('api/v1/loaner-fleet')
    ->name('loaner.api.')
    ->group(function () {
        // ── Fleet + page reads (were Inertia props) ─────────────────────────────
        Route::get('/fleet', [FleetController::class, 'index'])
            ->middleware('can:loaner.fleet.view.rooftop')->name('fleet');

        Route::get('/checkout-options', [CheckoutController::class, 'options'])
            ->middleware('can:loaner.checkout.create.rooftop')->name('checkout-options');

        Route::get('/plates', [PlateController::class, 'index'])
            ->middleware('can:loaner.fleet.view.rooftop')->name('plates');

        Route::get('/history/{vehicleId}', [HistoryController::class, 'show'])
            ->middleware('can:loaner.fleet.view.rooftop')->where('vehicleId', '[0-9a-f-]{36}')->name('history');

        Route::get('/vehicles/{id}', [VehicleController::class, 'show'])
            ->middleware('can:loaner.fleet.view.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.show');

        Route::get('/active-checkouts', [ActiveCheckoutsController::class, 'index'])
            ->middleware('can:loaner.fleet.view.rooftop')->name('active-checkouts');

        Route::get('/cost-report', [CostReportController::class, 'index'])
            ->middleware('can:loaner.reports.view.rooftop')->name('cost-report');

        // ── Integration reads (cross-plugin; degrade gracefully when sibling absent) ─
        Route::get('/assignable-staff', [IntegrationController::class, 'assignableStaff'])
            ->middleware('can:loaner.fleet.view.rooftop')->name('assignable-staff');

        Route::get('/inventory-vehicles', [IntegrationController::class, 'inventoryVehicles'])
            ->middleware('can:loaner.fleet.view.rooftop')->name('inventory-vehicles');

        Route::get('/inventory-vehicles/{vin}', [IntegrationController::class, 'lookupInventoryVehicle'])
            ->middleware('can:loaner.fleet.view.rooftop')->where('vin', '[A-Za-z0-9]{11,17}')->name('inventory-vehicles.lookup');

        // ── Checkout / check-in ─────────────────────────────────────────────────
        Route::post('/checkout', [CheckoutController::class, 'store'])
            ->middleware('can:loaner.checkout.create.rooftop')->name('checkout.store');

        Route::post('/checkin', [CheckinController::class, 'store'])
            ->middleware('can:loaner.checkout.create.rooftop')->name('checkin.store');

        // ── License plates ──────────────────────────────────────────────────────
        Route::post('/plates', [PlateController::class, 'store'])
            ->middleware('can:loaner.fleet.manage.rooftop')->name('plates.store');
        Route::put('/plates/{id}', [PlateController::class, 'update'])
            ->middleware('can:loaner.fleet.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('plates.update');

        // ── Vehicle CRUD ────────────────────────────────────────────────────────
        Route::post('/vehicles', [VehicleController::class, 'store'])
            ->middleware('can:loaner.fleet.manage.rooftop')->name('vehicles.store');
        Route::put('/vehicles/{id}', [VehicleController::class, 'update'])
            ->middleware('can:loaner.fleet.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.update');
        Route::delete('/vehicles/{id}', [VehicleController::class, 'destroy'])
            ->middleware('can:loaner.fleet.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.destroy');

        // ── Documents & Cost Entries ────────────────────────────────────────────
        Route::post('/vehicles/{id}/documents', [DocumentController::class, 'store'])
            ->middleware('can:loaner.fleet.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.documents.store');
        Route::post('/vehicles/{id}/costs', [CostEntryController::class, 'store'])
            ->middleware('can:loaner.fleet.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.costs.store');

        // ── Admin CRUD (plugin JSON admin base — Gotcha #17) ────────────────────
        Route::put('/vehicles/{id}/admin', [LoanerVehicleAdminController::class, 'update'])
            ->middleware('can:loaner.admin.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.admin.update');
        Route::delete('/vehicles/{id}/admin', [LoanerVehicleAdminController::class, 'softDelete'])
            ->middleware('can:loaner.admin.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.admin.softDelete');
        Route::post('/vehicles/{id}/admin/restore', [LoanerVehicleAdminController::class, 'restore'])
            ->middleware('can:loaner.admin.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('vehicles.admin.restore');

        Route::put('/checkouts/{id}/admin', [LoanerCheckoutAdminController::class, 'update'])
            ->middleware('can:loaner.admin.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('checkouts.admin.update');
        Route::delete('/checkouts/{id}/admin', [LoanerCheckoutAdminController::class, 'softDelete'])
            ->middleware('can:loaner.admin.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('checkouts.admin.softDelete');
        Route::post('/checkouts/{id}/admin/restore', [LoanerCheckoutAdminController::class, 'restore'])
            ->middleware('can:loaner.admin.manage.rooftop')->where('id', '[0-9a-f-]{36}')->name('checkouts.admin.restore');
    });
