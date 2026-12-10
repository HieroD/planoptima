<?php

namespace App\Enums;

enum UserRole: string
{
    case ProductionManager = 'production_manager';
    case Admin = 'admin';
}
