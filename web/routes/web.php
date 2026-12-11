<?php

use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\MonitoringController;
use App\Http\Controllers\Admin\SystemSettingsController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\AuthController;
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

Route::get('/login', [AuthController::class, 'showLogin'])->name('auth.login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('auth.login.store');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('auth.logout');
Route::get('/signup', [AuthController::class, 'showSignup'])->name('auth.signup');
Route::post('/signup', [AuthController::class, 'signup'])->name('auth.signup.store');

Route::middleware(['auth', 'auth.session', 'role:production_manager'])->group(function (): void {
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
    Route::get('/hasil-optimasi/{productionPlan}', [ProductionPlanController::class, 'result'])->whereNumber('productionPlan')->name('hasil-optimasi.show');
    Route::get('/hasil-optimasi/spk', [ProductionPlanController::class, 'spk'])->name('hasil-optimasi.spk');
    Route::get('/hasil-optimasi/{productionPlan}/spk', [ProductionPlanController::class, 'spk'])->whereNumber('productionPlan')->name('hasil-optimasi.spk.show');

    Route::get('/riwayat-perencanaan', [PlanningHistoryController::class, 'index'])->name('riwayat-perencanaan.index');
    Route::get('/riwayat-perencanaan/{productionPlan}', [PlanningHistoryController::class, 'show'])->name('riwayat-perencanaan.show');

    Route::get('/konfigurasi-pabrik', [FactoryConfigurationController::class, 'index'])->name('konfigurasi-pabrik.index');
    Route::post('/konfigurasi-pabrik', [FactoryConfigurationController::class, 'store'])->name('konfigurasi-pabrik.store');

    Route::get('/profil', [ProfileController::class, 'index'])->name('profil.index');
    Route::put('/profil', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profil/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::get('/styleguide', StyleguideController::class)->name('styleguide');
    Route::get('/features/{feature}', FeaturePlaceholderController::class)->name('features.show');
});

Route::middleware(['auth', 'auth.session', 'role:admin'])->group(function (): void {
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin.dashboard');

    Route::get('/admin/monitoring', [MonitoringController::class, 'index'])->name('admin.monitoring');
    Route::get('/admin/activity-logs', [AdminActivityLogController::class, 'index'])->name('admin.activity-logs');
    Route::get('/admin/settings', [SystemSettingsController::class, 'index'])->name('admin.settings');
    Route::post('/admin/settings/maintenance', [SystemSettingsController::class, 'toggleMaintenance'])->name('admin.settings.maintenance');

    Route::get('/admin/users', [UserManagementController::class, 'index'])->name('admin.users.index');
    Route::post('/admin/users', [UserManagementController::class, 'store'])->name('admin.users.store');
    Route::post('/admin/users/{user}/approve', [UserManagementController::class, 'approve'])->name('admin.users.approve');
    Route::post('/admin/users/{user}/reject', [UserManagementController::class, 'reject'])->name('admin.users.reject');
    Route::post('/admin/users/{user}/toggle-active', [UserManagementController::class, 'toggleActive'])->name('admin.users.toggle-active');
    Route::patch('/admin/users/{user}/role', [UserManagementController::class, 'role'])->name('admin.users.role');
});
