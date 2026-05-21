<?php

use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminReadingsController;
use App\Http\Controllers\Api\AdminSimulatorController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EmployeeDashboardController;
use App\Http\Controllers\Api\MeterReadingController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\ResidentDashboardController;
use App\Http\Controllers\Api\ResourceTypeController;
use App\Http\Controllers\Api\TariffController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureEmployee;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register']);
    Route::get('/residents', [AuthController::class, 'residents']);
    Route::post('/resident-login', [AuthController::class, 'residentLogin']);
    Route::post('/login', [AuthController::class, 'login']);

    Route::middleware([AuthenticateApiToken::class])->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
    });
});

Route::middleware([AuthenticateApiToken::class])->group(function (): void {
    Route::get('/resources', [ResourceTypeController::class, 'index']);

    Route::get('/news', [NewsController::class, 'index']);
    Route::get('/tariffs', [TariffController::class, 'index']);

    Route::get('/dashboard', [ResidentDashboardController::class, 'index']);

    Route::get('/readings', [MeterReadingController::class, 'index']);
    Route::post('/readings/manual', [MeterReadingController::class, 'storeManual']);
    Route::post('/readings/upload', [MeterReadingController::class, 'upload']);

    Route::post('/simulator/generate', [MeterReadingController::class, 'generate']);


    Route::prefix('employee')->middleware([EnsureEmployee::class])->group(function (): void {
        Route::get('/apartments', [EmployeeDashboardController::class, 'apartments']);
        Route::get('/dashboard', [EmployeeDashboardController::class, 'index']);
        Route::get('/readings', [AdminReadingsController::class, 'index']);
    });

    Route::prefix('admin')->middleware([EnsureAdmin::class])->group(function (): void {
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);

        Route::get('/users', [AdminUserController::class, 'index']);
        Route::post('/users', [AdminUserController::class, 'store']);
        Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus']);

        Route::get('/readings', [AdminReadingsController::class, 'index']);

        Route::get('/tariffs', [TariffController::class, 'adminIndex']);
        Route::post('/tariffs', [TariffController::class, 'store']);

        Route::get('/news', [NewsController::class, 'adminIndex']);
        Route::post('/news', [NewsController::class, 'store']);

        Route::post('/simulator/generate', [AdminSimulatorController::class, 'generate']);
    });
});
