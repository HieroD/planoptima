<?php

return [

    'facility_name' => env('FACILITY_NAME', 'Roti Makmur'),

    'manager_fallback' => env('MANAGER_NAME', 'Andi Pratama'),

    'plan' => [
        'S' => 0,
        'I' => 50,
        'batch' => 20,
        'alpha' => 0.9,
        'feasibility_gap_percent' => 5.0,
    ],

    'navigation' => [
        ['label' => 'Dashboard', 'icon' => 'fas-gauge-high', 'route' => 'dashboard'],
        ['label' => 'Data Permintaan', 'icon' => 'fas-database', 'route' => 'data-permintaan.index'],
        ['label' => 'Demand Forecasting', 'icon' => 'fas-chart-line', 'route' => 'demand-forecasting.index'],
        ['label' => 'Rencana Produksi', 'icon' => 'fas-clipboard-list', 'route' => 'rencana-produksi.index'],
        ['label' => 'Hasil Optimasi', 'icon' => 'fas-sliders', 'route' => 'hasil-optimasi.index'],
        ['label' => 'Konfigurasi Pabrik', 'icon' => 'fas-industry', 'route' => 'konfigurasi-pabrik.index'],
        ['label' => 'Riwayat Perencanaan', 'icon' => 'fas-clock-rotate-left', 'route' => 'riwayat-perencanaan.index'],
        ['label' => 'Profil', 'icon' => 'fas-user', 'route' => 'profil.index'],
    ],

    'features' => [
    ],

];
