<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\SmokeRunController;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/healthz', function (): JsonResponse {
    DB::select('SELECT 1');

    return response()->json([
        'status' => 'ok',
        'service' => 'asvp-web',
        'database' => config('database.default'),
    ]);
})->name('healthz');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/smoke-runs', [SmokeRunController::class, 'index'])->name('smoke-runs.index');
Route::post('/smoke-runs', [SmokeRunController::class, 'store'])->name('smoke-runs.store');
Route::get('/smoke-runs/{id}', [SmokeRunController::class, 'show'])->name('smoke-runs.show');
