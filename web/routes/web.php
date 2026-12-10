<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataPermintaanController;
use App\Http\Controllers\FactoryConfigurationController;
use App\Http\Controllers\FeaturePlaceholderController;
use App\Http\Controllers\ForecastController;
use App\Http\Controllers\PlanningHistoryController;
use App\Http\Controllers\ProductionPlanController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StyleguideController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
Route::get('/dashboard/trend', [DashboardController::class, 'trend'])->name('dashboard.trend');

Route::get('/data-permintaan', [DataPermintaanController::class, 'index'])->name('data-permintaan.index');
Route::post('/data-permintaan/upload', [DataPermintaanController::class, 'store'])->name('data-permintaan.store');

Route::get('/demand-forecasting', [ForecastController::class, 'index'])->name('demand-forecasting.index');
Route::post('/demand-forecasting/train', [ForecastController::class, 'train'])->name('demand-forecasting.train');

Route::get('/rencana-produksi', [ProductionPlanController::class, 'index'])->name('rencana-produksi.index');
Route::post('/rencana-produksi/preview', [ProductionPlanController::class, 'preview'])->name('rencana-produksi.preview');
Route::post('/rencana-produksi', [ProductionPlanController::class, 'store'])->name('rencana-produksi.store');

Route::get('/hasil-optimasi', [ProductionPlanController::class, 'result'])->name('hasil-optimasi.index');
Route::get('/hasil-optimasi/spk', [ProductionPlanController::class, 'spk'])->name('hasil-optimasi.spk');

Route::get('/riwayat-perencanaan', [PlanningHistoryController::class, 'index'])->name('riwayat-perencanaan.index');
Route::get('/riwayat-perencanaan/{productionPlan}', [PlanningHistoryController::class, 'show'])->name('riwayat-perencanaan.show');

Route::get('/konfigurasi-pabrik', [FactoryConfigurationController::class, 'index'])->name('konfigurasi-pabrik.index');
Route::post('/konfigurasi-pabrik', [FactoryConfigurationController::class, 'store'])->name('konfigurasi-pabrik.store');

Route::get('/profil', [ProfileController::class, 'index'])->name('profil.index');

Route::get('/styleguide', StyleguideController::class)->name('styleguide');
Route::get('/features/{feature}', FeaturePlaceholderController::class)->name('features.show');
