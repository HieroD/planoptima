<?php

namespace App\Enums;

enum PlanStatus: string
{
    case Layak = 'layak';
    case TidakLayak = 'tidak_layak';
    case Pending = 'pending';

    public function label(): string
    {
        return match ($this) {
            self::Layak => 'Layak',
            self::TidakLayak => 'Tidak Layak',
            self::Pending => 'Menunggu',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Layak => 'success',
            self::TidakLayak => 'danger',
            self::Pending => 'warning',
        };
    }

    /** Figma Riwayat vocabulary (display-only mapping, view-level). */
    public function figmaLabel(): string
    {
        return match ($this) {
            self::Layak => 'Feasible',
            self::TidakLayak => 'Infeasible',
            self::Pending => 'Draft',
        };
    }
}
