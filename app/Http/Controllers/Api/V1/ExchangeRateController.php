<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ExchangeRate;
use App\Models\Workspace;
use App\Support\Money\ExchangeRates;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExchangeRateController extends Controller
{
    /**
     * The rate between two currencies on one day, or 404 when none was entered.
     */
    public function __invoke(Request $request, Workspace $workspace, ExchangeRates $rates): JsonResponse
    {
        Gate::authorize('viewAny', ExchangeRate::class);

        $validated = $request->validate([
            'from' => ['required', 'size:3', Rule::exists('currencies', 'code')],
            'to' => ['required', 'size:3', Rule::exists('currencies', 'code')],
            'on' => ['required', 'date_format:Y-m-d'],
        ]);

        $day = CarbonImmutable::parse($validated['on']);
        $rate = $rates->rateFor($workspace, $validated['from'], $validated['to'], $day);

        abort_if($rate === null, 404);

        return response()->json([
            'rate' => (string) $rate->toScale(ExchangeRates::SCALE),
            'effective_on' => $day->toDateString(),
        ]);
    }
}
