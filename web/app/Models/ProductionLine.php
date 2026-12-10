<?php

namespace App\Models;

use Database\Factories\ProductionLineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionLine extends Model
{
    /** @use HasFactory<ProductionLineFactory> */
    use HasFactory;

    protected $fillable = [
        'line_id',
        'name',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<FactoryConfiguration, $this> */
    public function factoryConfigurations(): HasMany
    {
        return $this->hasMany(FactoryConfiguration::class);
    }

    /** @return HasMany<DemandDataset, $this> */
    public function demandDatasets(): HasMany
    {
        return $this->hasMany(DemandDataset::class);
    }

    /** @return HasMany<ForecastRun, $this> */
    public function forecastRuns(): HasMany
    {
        return $this->hasMany(ForecastRun::class);
    }

    /** @return HasMany<ProductionPlan, $this> */
    public function productionPlans(): HasMany
    {
        return $this->hasMany(ProductionPlan::class);
    }

    public function activeConfiguration(): ?FactoryConfiguration
    {
        return $this->factoryConfigurations()->where('is_active', true)->latest()->first();
    }
}
