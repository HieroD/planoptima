<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataPermintaanController;
use App\Http\Controllers\FeaturePlaceholderController;
use App\Http\Controllers\ForecastController;
use App\Http\Controllers\StyleguideController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard/trend', [DashboardController::class, 'trend'])->name('dashboard.trend');

Route::get('/data-permintaan', [DataPermintaanController::class, 'index'])->name('data-permintaan.index');
Route::post('/data-permintaan/upload', [DataPermintaanController::class, 'store'])->name('data-permintaan.store');

Route::get('/demand-forecasting', [ForecastController::class, 'index'])->name('demand-forecasting.index');
Route::post('/demand-forecasting/train', [ForecastController::class, 'train'])->name('demand-forecasting.train');

Route::get('/styleguide', StyleguideController::class)->name('styleguide');
Route::get('/features/{feature}', FeaturePlaceholderController::class)->name('features.show');
