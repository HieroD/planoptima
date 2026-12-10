<?php

namespace App\Enums;

enum PlanStatus: string
{
    case Layak = 'layak';
    case TidakLayak = 'tidak_layak';
    case Pending = 'pending';
}
