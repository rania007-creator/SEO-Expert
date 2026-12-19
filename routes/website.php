<?php

declare(strict_types=1);

use App\Http\Controllers\Execution\WebsiteChangesController;
use App\Http\Controllers\Execution\WebsiteConnectionController;
use Illuminate\Support\Facades\Route;

/*
 * Module 10: website connection and website changes. Loaded by WebsiteExecutionServiceProvider with the `web` middleware group.
 * Same protection as every project route: auth + verified e-mail + project membership; the website must be verified.
 * View: every member. Connect, test, disconnect: owner. Preview: editor and above. Rollback: SEO manager and above; "force": owner.
 */
Route::middleware(['auth', 'verified'])->group(function () {
    // Project-less sidebar entry: the current (or only) project's website page, or a project picker.
    Route::get('/website', [WebsiteConnectionController::class, 'overview'])->name('website.overview');

    Route::prefix('/projects/{project}/website')->middleware(['project.member', 'project.current', 'project.verified'])->group(function () {
        Route::get('/', [WebsiteConnectionController::class, 'index'])->name('website.index');
        Route::post('/', [WebsiteConnectionController::class, 'connect'])->middleware('throttle:10,1')->name('website.connect');
        Route::post('/test', [WebsiteConnectionController::class, 'test'])->middleware('throttle:10,1')->name('website.test');
        Route::delete('/', [WebsiteConnectionController::class, 'disconnect'])->name('website.disconnect');

        Route::get('/changes', [WebsiteChangesController::class, 'index'])->name('website.changes');
        Route::get('/changes/{action}', [WebsiteChangesController::class, 'show'])->whereNumber('action')->name('website.changes.show');
        Route::post('/changes/{action}/preview', [WebsiteChangesController::class, 'preview'])->whereNumber('action')->middleware('throttle:30,1')->name('website.changes.preview');
        Route::post('/changes/{action}/rollback', [WebsiteChangesController::class, 'rollback'])->whereNumber('action')->middleware('throttle:30,1')->name('website.changes.rollback');
    });
});
