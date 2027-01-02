<?php

use App\Http\Controllers\Internal\InternalOrderController;
use Illuminate\Support\Facades\Route;

/*
| Internal API for the owner's Bikri Hub MCP server. Bearer-token guarded
| inside the controller (hashed token in settings); 404 when not configured.
*/

Route::middleware('throttle:120,1,internal.r1')->group(function () {
    Route::get('/internal/orders', [InternalOrderController::class, 'index'])->name('internal.orders');
    Route::get('/internal/orders/{number}', [InternalOrderController::class, 'show'])
        ->where('number', '[A-Za-z0-9-]+')->name('internal.orders.show');
    Route::post('/internal/orders/{number}/status', [InternalOrderController::class, 'updateStatus'])
        ->where('number', '[A-Za-z0-9-]+')->name('internal.orders.status');
    Route::post('/internal/orders/{number}/supplier', [InternalOrderController::class, 'setSupplier'])
        ->where('number', '[A-Za-z0-9-]+')->name('internal.orders.supplier');
});
