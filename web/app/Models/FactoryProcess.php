<?php

namespace App\Models;

use App\Enums\OperationType;
use App\Enums\ProcessCode;
use App\Enums\TransferType;
use Database\Factories\FactoryProcessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FactoryProcess extends Model
{
    /** @use HasFactory<FactoryProcessFactory> */
    use HasFactory;

    protected $fillable = [
        'factory_configuration_id',
        'process_code',
        'name',
        'operation_type',
        'XLmin',
        'XLmax',
        'XMmin',
        'XMmax',
        'CMdaily',
        'rho',
        'conversion_in',
        'conversion_out',
        'conversion_ratio',
        'k_workers_per_machine',
        'k_machines_per_worker',
        'tset',
        'transfer_type',
        'transfer_time_unit',
        'transfer_time_batch',
    ];

    protected function casts(): array
    {
        return [
            'process_code' => ProcessCode::class,
            'operation_type' => OperationType::class,
            'transfer_type' => TransferType::class,
            'XLmin' => 'integer',
            'XLmax' => 'integer',
            'XMmin' => 'integer',
            'XMmax' => 'integer',
            'CMdaily' => 'decimal:2',
            'rho' => 'decimal:2',
            'conversion_in' => 'decimal:4',
            'conversion_out' => 'decimal:4',
            'conversion_ratio' => 'decimal:6',
            'k_workers_per_machine' => 'integer',
            'k_machines_per_worker' => 'integer',
            'tset' => 'decimal:2',
            'transfer_time_unit' => 'decimal:2',
            'transfer_time_batch' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<FactoryConfiguration, $this> */
    public function factoryConfiguration(): BelongsTo
    {
        return $this->belongsTo(FactoryConfiguration::class);
    }
}
