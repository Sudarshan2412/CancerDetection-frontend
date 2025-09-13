<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApiDocsController;

Route::get('/', function () {
    return view('welcome');
});

// API Documentation routes
Route::get('/docs', [ApiDocsController::class, 'index'])->name('api.docs');
Route::get('/api-docs.json', [ApiDocsController::class, 'openapi'])->name('api.docs.json');
