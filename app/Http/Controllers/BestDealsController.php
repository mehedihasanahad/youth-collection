<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\BestDealsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Returns the next page of home page "Best Deals" cards for the Load More button.
 */
class BestDealsController extends Controller
{
    public function __invoke(Request $request, BestDealsService $deals): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['required', 'integer', 'min:2', 'max:'.$deals->lastPage()],
            'seed' => ['required', 'integer', 'min:1', 'max:999999'],
        ]);

        $page = (int) $validated['page'];
        $seed = (int) $validated['seed'];

        $products = $deals->page($seed, $page);

        $html = '';

        foreach ($products as $product) {
            $html .= view('partials.deal-card', ['product' => $product])->render();
        }

        return response()->json([
            'html' => $html,
            'has_more' => $deals->hasMore($page),
            'next_page' => $page + 1,
        ]);
    }
}
