<?php

use App\Models\ProductionLine;

it('creates production line with unique line_id', function (): void {
    $line = ProductionLine::factory()->create(['line_id' => 'butter-bun']);

    expect($line->line_id)->toBe('butter-bun');
    expect(ProductionLine::where('line_id', 'butter-bun')->exists())->toBeTrue();
});

it('has butter-bun factory state', function (): void {
    $line = ProductionLine::factory()->butterBun()->create();

    expect($line->line_id)->toBe('butter-bun');
    expect($line->name)->toContain('Butter Bun');
});
