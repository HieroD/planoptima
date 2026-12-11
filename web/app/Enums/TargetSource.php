<?php

namespace App\Enums;

enum TargetSource: string
{
    case Manual = 'manual';
    case Forecast = 'forecast';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Forecast => 'Otomatis',
        };
    }

    /** Figma Riwayat vocabulary (display-only mapping, view-level). */
    public function figmaLabel(): string
    {
        return match ($this) {
            self::Manual => 'Manual Override',
            self::Forecast => 'ARIMA-LSTM',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Manual => 'warning',
            self::Forecast => 'neutral',
        };
    }
}
