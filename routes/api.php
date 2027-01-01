<?php

use App\Http\Controllers\Api\PmIntegrationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/pm')->group(function () {
    Route::get('/summary', [PmIntegrationController::class, 'summary']);
    Route::get('/tasks', [PmIntegrationController::class, 'tasks']);
    Route::get('/issues', [PmIntegrationController::class, 'issues']);
    Route::post('/tasks/from-analytics', [PmIntegrationController::class, 'createTaskFromAnalytics']);
});