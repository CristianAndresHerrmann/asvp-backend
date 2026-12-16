<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\SmokeRunController;
use App\Http\Controllers\VerificationRunController;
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

Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
Route::get('/projects/{project}/compare', [ProjectController::class, 'compare'])->name('projects.compare');

Route::get('/projects/{project}/runs/create', [VerificationRunController::class, 'create'])->name('runs.create');
Route::post('/projects/{project}/runs', [VerificationRunController::class, 'store'])->name('runs.store');
Route::get('/runs/{run}', [VerificationRunController::class, 'show'])->name('runs.show');
Route::get('/runs/{run}/edit', [VerificationRunController::class, 'edit'])->name('runs.edit');
Route::put('/runs/{run}', [VerificationRunController::class, 'update'])->name('runs.update');
Route::post('/runs/{run}/evidences/import', [VerificationRunController::class, 'importEvidence'])->name('runs.evidences.import');
Route::get('/runs/{run}/manifest', [VerificationRunController::class, 'manifest'])->name('runs.manifest');
