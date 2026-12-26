<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Recurring\CreateRecurringRule;
use App\Actions\Transactions\CorrectTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\StoreTransactionRequest;
use App\Http\Requests\Transactions\UpdateTransactionRequest;
use App\Http\Resources\MoneyJson;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\TransactionFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class TransactionController extends Controller
{
    /**
     * @var list<string>
     */
    private const RELATIONS = ['moneyAccount', 'toMoneyAccount', 'category.parent', 'party', 'recurringRule', 'attachments', 'creator'];

    /**
     * The same filters, summary and counts as the web list (FR-031), cursor-paginated for the phone.
     */
    public function index(Request $request, Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Transaction::class);

        $lookup = $request->has('client_request_id');
        $filters = $lookup
            ? new TransactionFilters(clientRequestId: $request->validate(['client_request_id' => ['required', 'uuid']])['client_request_id'])
            : TransactionFilters::fromArray($request->validate(TransactionFilters::rules()));

        $transactions = $filters->query($workspace)
            ->with(self::RELATIONS)
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->cursorPaginate(25, cursorName: $lookup ? 'lookup_cursor' : 'cursor');

        return TransactionResource::collection($transactions)->additional(['meta' => [
            'summary' => array_map(MoneyJson::of(...), $filters->summary($workspace)),
            'counts' => $filters->counts($workspace),
        ]]);
    }

    public function show(Workspace $workspace, Transaction $transaction): TransactionResource
    {
        Gate::authorize('view', $transaction);

        return TransactionResource::make($transaction->load([...self::RELATIONS, 'entries.reverses']));
    }

    /**
     * Safe to retry: the same client_request_id returns the first transaction with 200 (FR-032).
     */
    public function store(StoreTransactionRequest $request, Workspace $workspace, RecordTransaction $recordTransaction, CreateRecurringRule $createRecurringRule): JsonResponse
    {
        $data = TransactionData::fromInput($request->validated());
        $clientRequestId = $request->validated('client_request_id');

        $transaction = $request->filled('repeat')
            ? $createRecurringRule->handle($workspace, $data, $request->validated('repeat'), $request->user(), $clientRequestId)
            : $recordTransaction->handle($workspace, $data, $request->user(), $clientRequestId);

        $response = TransactionResource::make($transaction->load(self::RELATIONS))->response();

        return $transaction->wasRecentlyCreated
            ? $response->setStatusCode(201)
            : $response->setStatusCode(200)->header('Idempotent-Replayed', 'true');
    }

    public function update(UpdateTransactionRequest $request, Workspace $workspace, Transaction $transaction, CorrectTransaction $correctTransaction): TransactionResource
    {
        $corrected = $correctTransaction->handle(
            $transaction,
            TransactionData::fromInput($request->validated()),
            (int) $request->validated('version'),
            $request->user(),
        );

        return TransactionResource::make($corrected->load(self::RELATIONS));
    }

    public function destroy(Request $request, Workspace $workspace, Transaction $transaction, DeleteTransaction $deleteTransaction): Response
    {
        Gate::authorize('delete', $transaction);

        $validated = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        $deleteTransaction->handle($transaction, (int) $validated['version'], $request->user());

        return response()->noContent();
    }
}
