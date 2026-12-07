<?php

use App\Http\Controllers\MotifnesiaController;
use Illuminate\Support\Facades\Route;

Route::get('/', MotifnesiaController::class)->name('home');

Route::get('admin/payments', MotifnesiaController::class)->name('admin.payments.index');
Route::get('admin/packing', MotifnesiaController::class)->name('admin.packing.index');
Route::get('admin/warehouse-reports', MotifnesiaController::class)->name('admin.warehouse-reports.index');

foreach (require __DIR__.'/motifnesia.php' as [$name, $methods, $uri]) {
    Route::match(explode('|', $methods), $uri, MotifnesiaController::class)->name($name);
}
