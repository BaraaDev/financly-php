<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Debts\CreateDebt;
use App\Actions\Debts\DebtData;
use App\Enums\DebtDirection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Debts\StoreDebtRequest;
use App\Http\Resources\DebtResource;
use App\Http\Resources\DebtSummaryResource;
use App\Models\Debt;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\DebtSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DebtController extends Controller
{
    /**
     * The same filters, totals and chip counts as the web list (FR-020), cursor-paginated for the phone.
     */
    public function index(Request $request, Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Debt::class);

        $filters = $request->validate([
            'direction' => ['nullable', Rule::enum(DebtDirection::class)],
            'status' => ['nullable', Rule::in(['overdue', 'paid', 'written_off'])],
            'party' => ['nullable', 'string'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);

        $scope = Debt::query()
            ->when($filters['party'] ?? null, fn (Builder $query, string $party) => $query->whereRelation('party', 'ulid', $party))
            ->when($filters['currency'] ?? null, fn (Builder $query, string $currency) => $query->where('debts.currency', $currency));

        $debts = (clone $scope)
            ->with(['party', 'moneyAccount', 'installments' => fn (HasMany $installments) => $installments->chaperone('debt'), 'allInstallments', 'payments.moneyAccount'])
            ->when($filters['direction'] ?? null, fn (Builder $query, string $direction) => $query->where('direction', $direction))
            ->tap(fn (Builder $query) => match ($filters['status'] ?? null) {
                'overdue' => DebtSummary::whereOverdue($query, Clock::today()),
                'paid' => DebtSummary::wherePaid($query),
                'written_off' => $query->where('closed_reason', 'written_off'),
                default => null,
            })
            ->orderByDesc('started_on')
            ->orderByDesc('id')
            ->cursorPaginate(25);

        return DebtResource::collection($debts)->additional(['meta' => [
            'summary' => DebtSummaryResource::make(DebtSummary::for($workspace, $filters['party'] ?? null, $filters['currency'] ?? null))->resolve($request),
            'counts' => DebtSummary::counts($scope),
        ]]);
    }

    public function show(Workspace $workspace, Debt $debt): DebtResource
    {
        Gate::authorize('view', $debt);

        return DebtResource::make($debt->load(['party', 'moneyAccount', 'installments' => fn (HasMany $installments) => $installments->chaperone('debt'), 'payments.moneyAccount', 'followUps.creator']));
    }

    /**
     * Safe to retry: the same client_request_id returns the first debt with 200 (SC-005).
     */
    public function store(StoreDebtRequest $request, Workspace $workspace, CreateDebt $createDebt): JsonResponse
    {
        $debt = $createDebt->handle(
            $workspace,
            DebtData::fromInput($request->validated()),
            $request->user(),
            $request->validated('client_request_id'),
            $request->file('documents', []),
        );

        $response = DebtResource::make($debt->load(['party', 'moneyAccount', 'installments' => fn (HasMany $installments) => $installments->chaperone('debt'), 'payments.moneyAccount']))->response();

        return $debt->wasRecentlyCreated
            ? $response->setStatusCode(201)
            : $response->setStatusCode(200)->header('Idempotent-Replayed', 'true');
    }
}
