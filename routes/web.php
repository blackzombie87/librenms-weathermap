<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use LibrenmsWeathermap\Http\Controllers\ManagementController;
use LibrenmsWeathermap\Http\Controllers\WeathermapController;

/*
 * Authorization model (C3/C11):
 *   viewer   = Gate `global-read`   map page, image, thumb, and the map list (SinglePageHook MapListPage)
 *   manage   = Gate `admin`         everything under /manage (and the editor, routes/editor.php)
 *   settings = Gate `plugin.admin`  SettingsPage hook, matching LibreNMS' own plugin/settings route
 * Nothing is world-readable; every route needs a login. `weathermap.enabled` answers 404 while the plugin is
 * disabled. Routes are always registered (route cache safety), only the middleware gates them.
 *
 * The map list itself is NOT a route here: it is the SinglePageHook served by LibreNMS at
 * route('plugin.page', ['plugin' => 'weathermap']) = GET /plugin/weathermap.
 *
 * Route name                       -> controller method
 *   weathermap.show                   WeathermapController@show
 *   weathermap.image                  WeathermapController@image
 *   weathermap.thumb                  WeathermapController@thumb
 *   weathermap.manage.index           ManagementController@index
 *   weathermap.manage.upload          ManagementController@upload      (POST)
 *   weathermap.manage.create          ManagementController@create      (POST)
 *   weathermap.manage.config          ManagementController@viewConfig
 *   weathermap.manage.toggle          ManagementController@toggle      (POST)
 *   weathermap.manage.reorder         ManagementController@reorder     (POST)
 *   weathermap.manage.render          ManagementController@render      (POST)
 *   weathermap.manage.delete          ManagementController@destroy     (POST)
 *   weathermap.manage.settings        ManagementController@saveSettings (POST, can:plugin.admin)
 * Editor routes (weathermap.editor*) live in routes/editor.php (WP-09).
 */
Route::middleware(['web', 'auth', 'weathermap.enabled'])
    ->prefix('plugin/weathermap')
    ->name('weathermap.')
    ->group(function (): void {
        Route::middleware('can:global-read')->group(function (): void {
            Route::get('map/{map}', [WeathermapController::class, 'show'])->name('show');
            Route::get('map/{map}/image', [WeathermapController::class, 'image'])->name('image');
            Route::get('map/{map}/thumb', [WeathermapController::class, 'thumb'])->name('thumb');
        });

        Route::middleware('can:admin')->prefix('manage')->name('manage.')->group(function (): void {
            Route::get('/', [ManagementController::class, 'index'])->name('index');
            Route::post('upload', [ManagementController::class, 'upload'])->name('upload');
            Route::post('create', [ManagementController::class, 'create'])->name('create');
            Route::get('{map}/config', [ManagementController::class, 'viewConfig'])->name('config');
            Route::post('{map}/toggle', [ManagementController::class, 'toggle'])->name('toggle');
            Route::post('{map}/reorder', [ManagementController::class, 'reorder'])->name('reorder');
            Route::post('{map}/render', [ManagementController::class, 'render'])->name('render');
            Route::post('{map}/delete', [ManagementController::class, 'destroy'])->name('delete');
        });

        // plugin settings save (validated + merged, B15/S1); gated like LibreNMS' own plugin settings page
        Route::post('manage/settings', [ManagementController::class, 'saveSettings'])
            ->middleware('can:plugin.admin')->name('manage.settings');
    });
