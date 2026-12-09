<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FeaturePlaceholderController;
use App\Http\Controllers\StyleguideController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard/trend', [DashboardController::class, 'trend'])->name('dashboard.trend');

Route::get('/styleguide', StyleguideController::class)->name('styleguide');
Route::get('/features/{feature}', FeaturePlaceholderController::class)->name('features.show');
