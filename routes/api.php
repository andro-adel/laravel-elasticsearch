<?php

use App\Http\Controllers\RideSearchController;
use Illuminate\Support\Facades\Route;

Route::prefix('search')->name('search.')->group(function () {
    Route::get('rides',        [RideSearchController::class, 'search'])->name('rides');
    Route::get('rides/nearby', [RideSearchController::class, 'nearby'])->name('rides.nearby');
    Route::get('rides/stats',  [RideSearchController::class, 'stats'])->name('rides.stats');
    Route::get('rides/scroll', [RideSearchController::class, 'scroll'])->name('rides.scroll');
    Route::get('rides/health', [RideSearchController::class, 'health'])->name('rides.health');
});
