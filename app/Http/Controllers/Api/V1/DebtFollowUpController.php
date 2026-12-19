<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Debts\LogFollowUp;
use App\Enums\FollowUpChannel;
use App\Http\Controllers\Controller;
use App\Http\Requests\Debts\StoreFollowUpRequest;
use App\Http\Resources\DebtFollowUpResource;
use App\Models\Debt;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class DebtFollowUpController extends Controller
{
    public function store(StoreFollowUpRequest $request, Workspace $workspace, Debt $debt, LogFollowUp $logFollowUp): JsonResponse
    {
        $next = $request->validated('next_follow_up_on');

        $followUp = $logFollowUp->handle(
            $debt,
            FollowUpChannel::from($request->validated('channel')),
            $request->validated('note'),
            $next !== null ? CarbonImmutable::parse($next) : null,
            $request->user(),
        );

        return DebtFollowUpResource::make($followUp->load('creator'))->response()->setStatusCode(201);
    }
}
