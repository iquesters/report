<?php

use Illuminate\Support\Facades\Route;
use Iquesters\Report\Http\Controllers\ReportController;

// Hosts only; each report reads only the organisations its viewer administers.
Route::middleware(['web', 'auth', 'ensure.report.viewer'])->prefix('reports')->name('report.')->group(function () {
    Route::get('/', [ReportController::class, 'index'])->name('index');
    Route::get('/{key}', [ReportController::class, 'show'])->where('key', '[a-z0-9-]+')->name('show');
    Route::get('/{key}/download', [ReportController::class, 'download'])->where('key', '[a-z0-9-]+')->middleware('throttle:20,1,report-download')->name('download');
    Route::put('/{key}/columns', [ReportController::class, 'columns'])->where('key', '[a-z0-9-]+')->middleware('throttle:60,1,report-columns')->name('columns');
});
