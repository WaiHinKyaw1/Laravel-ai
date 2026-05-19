<?php

use App\Http\Controllers\VideoJobController;
use App\Http\Controllers\FrontendModuleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::apiResource('jobs', VideoJobController::class);

Route::prefix('frontend/modules')->group(function () {
    Route::get('{module}', [FrontendModuleController::class, 'index']);
    Route::post('{module}', [FrontendModuleController::class, 'store']);
    Route::get('{module}/{id}', [FrontendModuleController::class, 'show']);
});
