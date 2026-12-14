<?php

use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/up', [HealthCheckController::class, 'up'])->name('health.up');
