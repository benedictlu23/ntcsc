<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Settings\SystemParameterApiController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Derby API routes
Route::get('/derby/active-derby-types', [SystemParameterApiController::class, 'getActiveDerbyTypes'])->name('api.active.derby-types');
