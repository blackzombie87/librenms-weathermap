<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use LibrenmsWeathermap\Http\Controllers\EditorAssetController;
use LibrenmsWeathermap\Http\Controllers\EditorController;

/*
 * Editor routes (A6). Same gates as the manage routes: web, auth, weathermap.enabled, can:admin.
 *
 *   weathermap.editor         GET|POST editor?action=...&mapname=...   EditorController
 *   weathermap.editor.asset   GET editor-asset/{path}                  EditorAssetController@asset
 *   weathermap.editor.images  GET images/{path}                        EditorAssetController@images
 *   weathermap.editor.js      GET js/{file}                            EditorAssetController@js
 *
 * GET vs POST per action (405) is enforced in the controller, see Http\Editor\EditorActions.
 */
Route::middleware(['web', 'auth', 'weathermap.enabled', 'can:admin'])
    ->prefix('plugin/weathermap')
    ->name('weathermap.')
    ->group(function (): void {
        Route::match(['GET', 'POST'], 'editor', EditorController::class)->name('editor');
        Route::get('editor-asset/{path}', [EditorAssetController::class, 'asset'])->where('path', '.*')->name('editor.asset');
        Route::get('images/{path}', [EditorAssetController::class, 'images'])->where('path', '.*')->name('editor.images');
        Route::get('js/{file}', [EditorAssetController::class, 'js'])->name('editor.js');
    });
