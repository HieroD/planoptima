<?php

namespace App\Models;

use App\Enums\PlanStatus;
use App\Enums\TargetSource;
use Database\Factories\ProductionPlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionPlan extends Model
{
    /** @use HasFactory<ProductionPlanFactory> */
    use HasFactory;

    protected $fillable = [
        'production_line_id',
        'forecast_run_id',
        'demand_dataset_id',
        'target_source',
        'name',
        'target_yield',
        'result_yield',
        'gap',
        'toper',
        'cost',
        'xl',
        'xm',
        'Lact',
        'Mact',
        'S',
        'I',
        'batch',
        'alpha',
        'manual_reason',
        'status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'target_source' => TargetSource::class,
            'status' => PlanStatus::class,
            'target_yield' => 'integer',
            'result_yield' => 'integer',
            'gap' => 'integer',
            'toper' => 'decimal:2',
            'cost' => 'decimal:2',
            'xl' => 'array',
            'xm' => 'array',
            'Lact' => 'integer',
            'Mact' => 'integer',
            'S' => 'decimal:2',
            'I' => 'decimal:2',
            'batch' => 'integer',
            'alpha' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ProductionLine, $this> */
    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    /** @return BelongsTo<ForecastRun, $this> */
    public function forecastRun(): BelongsTo
    {
        return $this->belongsTo(ForecastRun::class);
    }

    /** @return BelongsTo<DemandDataset, $this> */
    public function demandDataset(): BelongsTo
    {
        return $this->belongsTo(DemandDataset::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
