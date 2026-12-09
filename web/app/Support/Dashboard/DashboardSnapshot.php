<?php

namespace App\Support\Dashboard;

use Illuminate\Support\Carbon;

final readonly class DashboardSnapshot
{
    /**
     * @param  array<string, mixed>|null  $trend
     * @param  array<string, mixed>|null  $plan
     */
    public function __construct(
        public DashboardState $state,
        public ?string $lineId = null,
        public ?string $periodLabel = null,
        public ?array $trend = null,
        public ?float $forecastTotal = null,
        public ?float $forecastDelta = null,
        public ?int $forecastHorizon = null,
        public ?int $targetBatch = null,
        public ?bool $targetFeasible = null,
        public ?float $cost = null,
        public ?float $toper = null,
        public ?float $maxHours = null,
        public ?array $plan = null,
    ) {}

    public function showsDashboard(): bool
    {
        return $this->state->showsDashboard();
    }

    public function hasForecast(): bool
    {
        return $this->forecastTotal !== null;
    }

    public function hasPlan(): bool
    {
        return $this->plan !== null;
    }

    public function forecastValue(): string
    {
        return $this->forecastTotal === null ? '—' : $this->formatNumber($this->forecastTotal);
    }

    public function forecastHint(): string
    {
        if ($this->forecastTotal === null) {
            return 'Belum ada forecasting';
        }

        if ($this->forecastDelta !== null) {
            $sign = $this->forecastDelta >= 0 ? '+' : '-';

            return $sign.$this->formatDecimal(abs($this->forecastDelta)).'% dari periode sebelumnya · unit';
        }

        return $this->forecastHorizon === null
            ? 'Total periode berjalan · unit'
            : 'Total '.$this->forecastHorizon.' hari ke depan · unit';
    }

    public function targetValue(): string
    {
        return $this->targetBatch === null ? '—' : $this->formatNumber($this->targetBatch);
    }

    /**
     * @return array{label: string, tone: string}
     */
    public function targetBadge(): array
    {
        if ($this->targetFeasible === true) {
            return ['label' => 'LAYAK', 'tone' => 'success'];
        }

        if ($this->targetFeasible === false) {
            return ['label' => 'TIDAK LAYAK', 'tone' => 'danger'];
        }

        if ($this->targetBatch !== null) {
            return ['label' => 'Menunggu rencana', 'tone' => 'neutral'];
        }

        return ['label' => 'Belum tersedia', 'tone' => 'neutral'];
    }

    public function targetHint(): string
    {
        return $this->targetBatch === null
            ? 'Belum ada forecasting'
            : 'Target batch dari forecasting';
    }

    public function costValue(): string
    {
        return $this->cost === null ? '—' : $this->formatCompactCurrency($this->cost * 1000);
    }

    public function costHint(): string
    {
        if ($this->cost === null || $this->targetBatch === null || $this->targetBatch <= 0) {
            return 'Belum ada rencana';
        }

        return 'Rp '.$this->formatNumber(($this->cost * 1000) / $this->targetBatch).' / unit';
    }

    public function toperValue(): string
    {
        return $this->toper === null ? '—' : $this->formatDecimal($this->toper).' jam';
    }

    public function toperHint(): string
    {
        if ($this->toper === null) {
            return 'Belum ada rencana';
        }

        return $this->maxHours === null
            ? 'per hari'
            : 'per hari · maks. '.$this->formatDecimal($this->maxHours).' jam';
    }

    public function planDate(): string
    {
        $createdAt = $this->plan['created_at'] ?? null;

        if ($createdAt === null) {
            return 'Belum ada rencana produksi';
        }

        return Carbon::parse($createdAt)->locale('id')->translatedFormat('d M Y, H:i');
    }

    public function planFeasible(): bool
    {
        return $this->targetFeasible === true;
    }

    /**
     * @return array{label: string, tone: string}
     */
    public function planBadge(): array
    {
        return $this->targetBadge();
    }

    public function workersCount(): int
    {
        return (int) ($this->plan['Lact'] ?? 0);
    }

    public function machinesCount(): int
    {
        return (int) ($this->plan['Mact'] ?? 0);
    }

    public function planTargetValue(): string
    {
        return isset($this->plan['target_yield'])
            ? $this->formatNumber((float) $this->plan['target_yield'])
            : '—';
    }

    public function planOutputValue(): string
    {
        return isset($this->plan['result_yield'])
            ? $this->formatNumber((float) $this->plan['result_yield'])
            : '—';
    }

    private function formatNumber(float|int $value): string
    {
        return number_format((float) $value, 0, ',', '.');
    }

    private function formatDecimal(float|int $value): string
    {
        return number_format((float) $value, 1, ',', '.');
    }

    private function formatCompactCurrency(float $value): string
    {
        if ($value >= 1_000_000_000) {
            return 'Rp '.number_format($value / 1_000_000_000, 2, ',', '.').'M';
        }

        if ($value >= 1_000_000) {
            return 'Rp '.number_format($value / 1_000_000, 2, ',', '.').'jt';
        }

        return 'Rp '.$this->formatNumber($value);
    }
}
