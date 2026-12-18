<?php

use App\Enums\Permission;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Map\BuildingController;
use App\Http\Controllers\Map\CampusShapeController;
use App\Http\Controllers\Map\MapController;
use App\Http\Controllers\Map\MapDataController;
use App\Http\Controllers\Map\ZoneController;
use App\Http\Controllers\UserController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');
Route::put('locale', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    // When someone else deleted it while this person was editing.
    $gone = fn (): RedirectResponse => back()->withErrors(['version' => __('common.gone')]);

    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('map/data', MapDataController::class)->name('map.data');
    Route::get('map/{campus?}', MapController::class)->name('map');

    Route::middleware('can:'.Permission::EditShapes->value)->prefix('map')->name('map.')->group(function () use ($gone) {
        Route::patch('campuses/{campus}', [CampusShapeController::class, 'update'])->name('campuses.update');
        Route::post('campuses/{campus}/zones', [ZoneController::class, 'store'])->name('zones.store');
        Route::patch('zones/{zone}', [ZoneController::class, 'update'])->name('zones.update')->missing($gone);
        Route::delete('zones/{zone}', [ZoneController::class, 'destroy'])->name('zones.destroy')->missing($gone);
        Route::post('campuses/{campus}/buildings', [BuildingController::class, 'store'])->name('buildings.store');
        Route::patch('buildings/{building}', [BuildingController::class, 'update'])->name('buildings.update')->missing($gone);
        Route::delete('buildings/{building}', [BuildingController::class, 'destroy'])->name('buildings.destroy')->missing($gone);
    });

    Route::middleware('can:'.Permission::ManageUsers->value)->group(function () {
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
    });
});

require __DIR__.'/settings.php';
