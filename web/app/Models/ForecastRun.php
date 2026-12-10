<?php

namespace App\Models;

use App\Enums\ForecastStatus;
use Database\Factories\ForecastRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForecastRun extends Model
{
    /** @use HasFactory<ForecastRunFactory> */
    use HasFactory;

    protected $fillable = [
        'demand_dataset_id',
        'production_line_id',
        'horizon',
        'arima_order',
        'ensemble_weights',
        'metrics',
        'e_alpha',
        'status',
        'error_message',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'horizon' => 'integer',
            'arima_order' => 'array',
            'ensemble_weights' => 'array',
            'metrics' => 'array',
            'e_alpha' => 'decimal:2',
            'status' => ForecastStatus::class,
        ];
    }

    /** @return BelongsTo<DemandDataset, $this> */
    public function demandDataset(): BelongsTo
    {
        return $this->belongsTo(DemandDataset::class);
    }

    /** @return BelongsTo<ProductionLine, $this> */
    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ProductionPlan, $this> */
    public function productionPlans(): HasMany
    {
        return $this->hasMany(ProductionPlan::class);
    }
}
