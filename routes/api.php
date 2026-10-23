<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Settings\SystemParameterApiController;
use App\Http\Controllers\Api\DerbyApiController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Derby API SCREEN
Route::get('/derby/active-derby-types', [SystemParameterApiController::class, 'getActiveDerbyTypes'])->name('api.active.derby-types');
Route::get('/cockfights/categories', [SystemParameterApiController::class, 'getCockfightCategories'])->name('api.cockfights.categories'); 


// ENTRIES API SCREEN
Route::get('/derby/active-derby', [DerbyApiController::class, 'getActiveDerby'])->name('api.active.derby');

// show derby entries
Route::get('/derby/derby-entries', [DerbyApiController::class, 'getDerbyEntries'])->name('api.derby.entries');
