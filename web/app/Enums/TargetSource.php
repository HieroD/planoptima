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

    public function tone(): string
    {
        return match ($this) {
            self::Manual => 'warning',
            self::Forecast => 'neutral',
        };
    }
}
