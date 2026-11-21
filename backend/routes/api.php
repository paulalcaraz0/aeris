<?php

use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DensityThresholdController;
use App\Http\Controllers\MonitoringAreaController;
use App\Http\Controllers\UserDashboardController;
use App\Http\Controllers\UserSettingsController;
use App\Http\Controllers\VideoUploadController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:registration');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'role:user,admin'])->group(function (): void {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/videos', [VideoUploadController::class, 'index']);
    Route::post('/videos', [VideoUploadController::class, 'store'])->middleware('throttle:uploads');
    Route::get('/videos/{videoUpload}', [VideoUploadController::class, 'show']);
    Route::get('/videos/{videoUpload}/recording', [VideoUploadController::class, 'recording']);
    Route::delete('/videos/{videoUpload}', [VideoUploadController::class, 'destroy']);
    Route::post('/videos/{videoUpload}/analyze', [VideoUploadController::class, 'analyze'])->middleware('throttle:analysis');
    Route::get('/videos/{videoUpload}/progress', [VideoUploadController::class, 'progress']);
    Route::middleware('role:user,admin')->prefix('user-dashboard')->group(function (): void {
        Route::get('/settings', [UserSettingsController::class, 'show']);
        Route::patch('/settings', [UserSettingsController::class, 'save']);
        Route::post('/settings/password', [UserSettingsController::class, 'password']);
        Route::post('/settings/photo', [UserSettingsController::class, 'uploadPhoto']);
        Route::get('/settings/photo', [UserSettingsController::class, 'photo']);
        Route::post('/settings/deactivate', [UserSettingsController::class, 'deactivate']);
        Route::get('/summary', [UserDashboardController::class, 'summary']);
        Route::get('/analyses', [UserDashboardController::class, 'analyses']);
        Route::get('/analyses/{videoUpload}', [UserDashboardController::class, 'detail']);
        Route::get('/monitoring-areas', [UserDashboardController::class, 'areas']);
    });
    Route::middleware('role:admin')->prefix('dashboard')->group(function (): void {
        Route::get('/summary', [DashboardController::class, 'summary']);
        Route::get('/analyses', [DashboardController::class, 'analyses']);
        Route::get('/analyses/{videoUpload}', [DashboardController::class, 'detail']);
        Route::get('/monitoring-areas', [DashboardController::class, 'areas']);
        Route::get('/density-thresholds', [DashboardController::class, 'thresholds']);
    });

    Route::middleware('role:admin')->prefix('admin')->group(function (): void {
        Route::get('/settings', [AdminSettingsController::class, 'show']);
        Route::patch('/settings', [AdminSettingsController::class, 'save']);
        Route::patch('/settings/profile', [AdminSettingsController::class, 'profile']);
        Route::put('/settings/preferences', [AdminSettingsController::class, 'preferences']);
        Route::put('/settings/thresholds', [AdminSettingsController::class, 'saveThresholds']);
        Route::post('/settings/password', [AdminSettingsController::class, 'password']);
        Route::post('/settings/photo', [AdminSettingsController::class, 'uploadPhoto']);
        Route::get('/settings/photo', [AdminSettingsController::class, 'photo']);
        Route::post('/settings/deactivate', [AdminSettingsController::class, 'deactivate']);
        Route::get('/users', [AdminUserController::class, 'index']);
        Route::post('/users', [AdminUserController::class, 'store']);
        Route::patch('/users/{user}', [AdminUserController::class, 'update']);
        Route::post('/users/{user}/reset-password', [AdminUserController::class, 'resetPassword']);
        Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole']);
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy']);
        Route::apiResource('monitoring-areas', MonitoringAreaController::class)->except(['show']);
        Route::apiResource('density-thresholds', DensityThresholdController::class)->except(['show']);
    });
});
