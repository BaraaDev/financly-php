<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardResource;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\DashboardFigures;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * The same figures as the web dashboard, for one month (FR-031).
     */
    public function __invoke(Request $request, Workspace $workspace): DashboardResource
    {
        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $month = isset($validated['month']) ? CarbonImmutable::parse($validated['month'].'-01') : Clock::today()->startOfMonth();

        return DashboardResource::make(DashboardFigures::for($workspace, $month));
    }
}
