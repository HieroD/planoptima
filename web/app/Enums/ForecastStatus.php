<?php

namespace App\Enums;

enum ForecastStatus: string
{
    case Training = 'training';
    case Completed = 'completed';
    case Failed = 'failed';
}
