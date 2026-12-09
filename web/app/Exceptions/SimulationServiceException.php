<?php

namespace App\Exceptions;

use RuntimeException;

class SimulationServiceException extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('Layanan simulasi tidak tersedia.');
    }
}
