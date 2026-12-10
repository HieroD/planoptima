<?php

namespace App\Models;

use Database\Factories\DemandDatasetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DemandDataset extends Model
{
    /** @use HasFactory<DemandDatasetFactory> */
    use HasFactory;

    protected $fillable = [
        'production_line_id',
        'original_filename',
        'row_count',
        'date_start',
        'date_end',
        'n_missing',
        'n_zero',
        'pi_day',
        'metadata',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'row_count' => 'integer',
            'date_start' => 'date',
            'date_end' => 'date',
            'n_missing' => 'integer',
            'n_zero' => 'integer',
            'pi_day' => 'array',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<ProductionLine, $this> */
    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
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
}
