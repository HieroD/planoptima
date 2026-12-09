<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class FeaturePlaceholderController extends Controller
{
    public function __invoke(string $feature): View
    {
        $definition = config("planoptima.features.{$feature}");

        abort_if($definition === null, 404);

        return view('feature-placeholder', [
            'feature' => $feature,
            'definition' => $definition,
        ]);
    }
}
