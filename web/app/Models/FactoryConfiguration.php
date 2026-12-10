<?php

namespace App\Models;

use Database\Factories\FactoryConfigurationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FactoryConfiguration extends Model
{
    /** @use HasFactory<FactoryConfigurationFactory> */
    use HasFactory;

    protected $fillable = [
        'production_line_id',
        'version',
        'Rmin',
        'Rmax',
        'Tmax',
        'CLdaily',
        'train_n_samples',
        'train_splits',
        'is_active',
        'change_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'Rmin' => 'integer',
            'Rmax' => 'integer',
            'Tmax' => 'decimal:2',
            'CLdaily' => 'decimal:2',
            'train_n_samples' => 'integer',
            'train_splits' => 'array',
            'is_active' => 'boolean',
        ];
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

    /** @return HasMany<FactoryProcess, $this> */
    public function processes(): HasMany
    {
        return $this->hasMany(FactoryProcess::class);
    }
}
