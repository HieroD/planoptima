<?php

namespace App\Support\Dashboard;

enum DashboardState: string
{
    case ServiceUnavailable = 'service_unavailable';
    case LineMissing = 'line_missing';
    case DatasetMissing = 'dataset_missing';
    case Ready = 'ready';

    public function showsDashboard(): bool
    {
        return $this === self::Ready;
    }
}
