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
        ['label' => 'Data Permintaan', 'icon' => 'fas-database', 'feature' => 'data-permintaan'],
        ['label' => 'Demand Forecasting', 'icon' => 'fas-chart-line', 'feature' => 'demand-forecasting'],
        ['label' => 'Rencana Produksi', 'icon' => 'fas-clipboard-list', 'feature' => 'rencana-produksi'],
        ['label' => 'Hasil Optimasi', 'icon' => 'fas-sliders', 'feature' => 'hasil-optimasi'],
        ['label' => 'Konfigurasi Pabrik', 'icon' => 'fas-industry', 'feature' => 'konfigurasi-pabrik'],
        ['label' => 'Riwayat Perencanaan', 'icon' => 'fas-clock-rotate-left', 'feature' => 'riwayat-perencanaan'],
    ],

    'features' => [
        'data-permintaan' => [
            'label' => 'Data Permintaan',
            'icon' => 'fas-database',
            'description' => 'Unggah dan validasi data permintaan historis.',
        ],
        'demand-forecasting' => [
            'label' => 'Demand Forecasting',
            'icon' => 'fas-chart-line',
            'description' => 'Latih model ARIMA-LSTM dan tinjau metrik peramalan.',
        ],
        'rencana-produksi' => [
            'label' => 'Rencana Produksi',
            'icon' => 'fas-clipboard-list',
            'description' => 'Tentukan target produksi dan batasan operasional.',
        ],
        'hasil-optimasi' => [
            'label' => 'Hasil Optimasi',
            'icon' => 'fas-sliders',
            'description' => 'Tinjau komposisi pekerja, mesin, biaya, dan waktu.',
        ],
        'konfigurasi-pabrik' => [
            'label' => 'Konfigurasi Pabrik',
            'icon' => 'fas-industry',
            'description' => 'Atur proses, kapasitas, batasan sumber daya, dan biaya.',
        ],
        'riwayat-perencanaan' => [
            'label' => 'Riwayat Perencanaan',
            'icon' => 'fas-clock-rotate-left',
            'description' => 'Lihat rencana produksi yang pernah dibuat.',
        ],
        'profil' => [
            'label' => 'Profil dan Pengaturan',
            'icon' => 'fas-user',
            'description' => 'Kelola akun dan preferensi sistem.',
        ],
    ],

];
