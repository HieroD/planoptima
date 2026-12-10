<?php

use App\Models\DemandDataset;

it('stores pi_day json and metadata', function (): void {
    $ds = DemandDataset::factory()->create([
        'pi_day' => ['0' => 0.14, '1' => 0.15, '2' => 0.14, '3' => 0.15, '4' => 0.16, '5' => 0.12, '6' => 0.14],
    ]);

    expect(array_sum($ds->pi_day))->toBeGreaterThan(0.99)
        ->and(array_sum($ds->pi_day))->toBeLessThan(1.01);
});

it('belongs to production line', function (): void {
    $ds = DemandDataset::factory()->create();

    expect($ds->productionLine)->not->toBeNull()
        ->and($ds->productionLine->line_id)->toBeString();
});
