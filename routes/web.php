<?php

use App\Enums\Permission;
use App\Http\Controllers\Academic\GroupController;
use App\Http\Controllers\Academic\LecturerController;
use App\Http\Controllers\Academic\TermController;
use App\Http\Controllers\ChangeLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Map\BuildingController;
use App\Http\Controllers\Map\CampusShapeController;
use App\Http\Controllers\Map\MapController;
use App\Http\Controllers\Map\MapDataController;
use App\Http\Controllers\Map\ZoneController;
use App\Http\Controllers\Rooms\RoomBlockController;
use App\Http\Controllers\Rooms\RoomController;
use App\Http\Controllers\Rooms\RoomImportController;
use App\Http\Controllers\Schedules\AuditController;
use App\Http\Controllers\Schedules\ClassController;
use App\Http\Controllers\Schedules\MoveController;
use App\Http\Controllers\Schedules\RulesController;
use App\Http\Controllers\Schedules\ScheduleController;
use App\Http\Controllers\Schedules\ScheduleImportController;
use App\Http\Controllers\Travel\TravelController;
use App\Http\Controllers\Travel\TravelDataController;
use App\Http\Controllers\Travel\TravelOverrideController;
use App\Http\Controllers\Travel\TravelRunController;
use App\Http\Controllers\Travel\TravelSettingsController;
use App\Http\Controllers\UserController;
use App\Scheduling\Models\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Any other text isn't a number that the database can look up, so there is no
// such page.
Route::patterns(array_fill_keys(
    ['block', 'building', 'class', 'from', 'group', 'lecturer', 'override', 'room', 'run', 'schedule', 'term', 'to', 'user', 'zone'],
    '[0-9]{1,18}',
));

Route::inertia('/', 'welcome')->name('home');
Route::put('locale', [LocaleController::class, 'update'])->name('locale.update');

// Where people go when someone else just deleted what they want to open.
$goneTo = fn (Closure $list): Closure => function (Request $request) use ($list): RedirectResponse {
    Inertia::flash('toast', ['type' => 'error', 'message' => __('common.gone')]);

    return $list($request);
};

Route::middleware(['auth', 'verified'])->group(function () use ($goneTo) {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::get('map/data', MapDataController::class)->name('map.data');
    Route::get('map/{campus?}', MapController::class)->name('map');

    Route::middleware('can:'.Permission::EditShapes->value)->prefix('map')->name('map.')->group(function () {
        // When someone else deleted it while this person was editing.
        $gone = fn (): RedirectResponse => back()->withErrors(['version' => __('common.gone')]);

        Route::patch('campuses/{campus}', [CampusShapeController::class, 'update'])->name('campuses.update');
        Route::post('campuses/{campus}/zones', [ZoneController::class, 'store'])->name('zones.store');
        Route::patch('zones/{zone}', [ZoneController::class, 'update'])->name('zones.update')->missing($gone);
        Route::delete('zones/{zone}', [ZoneController::class, 'destroy'])->name('zones.destroy')->missing($gone);
        Route::post('campuses/{campus}/buildings', [BuildingController::class, 'store'])->name('buildings.store');
        Route::patch('buildings/{building}', [BuildingController::class, 'update'])->name('buildings.update')->missing($gone);
        Route::delete('buildings/{building}', [BuildingController::class, 'destroy'])->name('buildings.destroy')->missing($gone);
    });

    Route::get('rooms', [RoomController::class, 'index'])->name('rooms.index');
    Route::middleware('can:'.Permission::ManageRooms->value)->group(function () use ($goneTo) {
        // Before rooms/{room}, or "import" would be a room.
        Route::prefix('rooms/import')->name('rooms.import.')->controller(RoomImportController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'store')->name('store');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::get('template.{format}', 'template')->whereIn('format', ['xlsx', 'csv'])->name('template');
        });

        Route::resource('rooms', RoomController::class)->except(['index', 'show'])
            ->missing($goneTo(fn (): RedirectResponse => to_route('rooms.index')));
        Route::resource('rooms.blocks', RoomBlockController::class)->only(['store', 'destroy'])->scoped();
    });
    Route::get('rooms/{room}', [RoomController::class, 'show'])->name('rooms.show');

    Route::middleware('can:'.Permission::ManageSchedules->value)->prefix('schedules')->name('schedules.')->group(function () use ($goneTo) {
        // Before schedules/{schedule}, or "import" would be a schedule.
        Route::prefix('import')->name('import.')->controller(ScheduleImportController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'store')->name('store');
            Route::put('/', 'update')->name('update');
            Route::delete('/', 'destroy')->name('destroy');
            Route::get('template.{format}', 'template')->whereIn('format', ['xlsx', 'csv'])->name('template');
        });

        $gone = $goneTo(fn (): RedirectResponse => to_route('schedules.index'));

        Route::get('/', [ScheduleController::class, 'index'])->name('index');
        Route::get('{schedule}', [ScheduleController::class, 'show'])->name('show')->missing($gone);
        Route::delete('{schedule}', [ScheduleController::class, 'destroy'])->name('destroy')->missing($gone);
        Route::get('{schedule}/moves', MoveController::class)->name('moves')->missing($gone);
        Route::post('{schedule}/audits', [AuditController::class, 'store'])->name('audits.store')->missing($gone);
    });
    Route::resource('schedules.classes', ClassController::class)
        ->except('show')
        ->scoped()
        ->middleware('can:'.Permission::ManageSchedules->value)
        ->missing($goneTo(fn (Request $request): RedirectResponse => $request->route('schedule') instanceof Schedule
            ? to_route('schedules.classes.index', $request->route('schedule'))
            : to_route('schedules.index')));

    Route::middleware('can:'.Permission::ManageSchedules->value)->group(function () use ($goneTo) {
        Route::resource('groups', GroupController::class)->except('show')
            ->missing($goneTo(fn (): RedirectResponse => to_route('groups.index')));
        Route::resource('lecturers', LecturerController::class)->except('show')
            ->missing($goneTo(fn (): RedirectResponse => to_route('lecturers.index')));
    });

    Route::middleware('can:'.Permission::ManageRules->value)->group(function () use ($goneTo) {
        Route::get('rules', [RulesController::class, 'edit'])->name('rules.edit');
        Route::put('rules', [RulesController::class, 'update'])->name('rules.update');
        Route::resource('terms', TermController::class)->except('show')
            ->missing($goneTo(fn (): RedirectResponse => to_route('terms.index')));
    });

    Route::prefix('travel')->name('travel.')->group(function () {
        Route::get('/', [TravelController::class, 'index'])->name('index');
        Route::get('data', TravelDataController::class)->name('data');
        Route::get('{from}/{to}', [TravelController::class, 'show'])->name('show');
    });
    Route::middleware('can:'.Permission::ManageTravel->value)->prefix('travel')->name('travel.')->group(function () {
        $gone = fn (): RedirectResponse => back()->withErrors(['version' => __('common.gone')]);

        Route::get('settings', [TravelSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [TravelSettingsController::class, 'update'])->name('settings.update');

        Route::post('{from}/{to}/runs', [TravelRunController::class, 'store'])->name('runs.store');
        Route::delete('runs/{run}', [TravelRunController::class, 'destroy'])->name('runs.destroy')->missing($gone);
        Route::put('{from}/{to}/overrides/{mode}', [TravelOverrideController::class, 'update'])->name('overrides.update');
        Route::delete('overrides/{override}', [TravelOverrideController::class, 'destroy'])->name('overrides.destroy')->missing($gone);
    });

    Route::middleware('can:'.Permission::ManageUsers->value)->group(function () {
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
    });

    Route::get('change-log', ChangeLogController::class)
        ->middleware('can:'.Permission::ViewChangeLog->value)
        ->name('change-log');
});

// Every other address. In the "web" group, so the page knows who is reading and
// in what language. Route::fallback() would answer 405 to anything but GET.
Route::any('{address}', fn () => abort(404))->where('address', '.*')->fallback();

require __DIR__.'/settings.php';
