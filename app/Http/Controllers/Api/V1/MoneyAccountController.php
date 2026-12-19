<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Accounts\ArchiveMoneyAccount;
use App\Actions\Accounts\CreateMoneyAccount;
use App\Actions\Accounts\RestoreMoneyAccount;
use App\Actions\Accounts\UpdateMoneyAccount;
use App\Exceptions\NonZeroBalance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Accounts\StoreMoneyAccountRequest;
use App\Http\Requests\Accounts\UpdateMoneyAccountRequest;
use App\Http\Resources\MoneyAccountResource;
use App\Http\Resources\MoneyJson;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\AccountBalance;
use App\Support\Finance\AccountBalances;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class MoneyAccountController extends Controller
{
    /**
     * Accounts grouped by kind with their balances and the available total (FR-004).
     */
    public function index(Request $request, Workspace $workspace): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', MoneyAccount::class);

        $accounts = MoneyAccount::query()
            ->when($request->boolean('archived'), fn ($query) => $query->archived(), fn ($query) => $query->active())
            ->ordered()
            ->get()
            ->sortBy(fn (MoneyAccount $account): string => $account->kind->displayGroup())
            ->values();

        $calculator = AccountBalances::for($workspace);
        $balances = $calculator->of($accounts)->values();
        $available = $calculator->available($balances);

        return MoneyAccountResource::collection($balances)->additional(['meta' => [
            'available' => MoneyJson::of($available['value']),
            'accounts' => $available['accounts'],
            'currencies' => $available['currencies'],
            'excluded_for_missing_rate' => $available['excluded']->map(fn (AccountBalance $balance): string => $balance->account->ulid)->values()->all(),
        ]]);
    }

    public function store(StoreMoneyAccountRequest $request, Workspace $workspace, CreateMoneyAccount $createMoneyAccount): JsonResponse
    {
        $account = $createMoneyAccount->handle($workspace, $request->validated(), $request->user());

        return MoneyAccountResource::make(AccountBalances::for($workspace)->balanceOf($account))->response()->setStatusCode(201);
    }

    public function update(UpdateMoneyAccountRequest $request, Workspace $workspace, MoneyAccount $moneyAccount, UpdateMoneyAccount $updateMoneyAccount): MoneyAccountResource
    {
        $updateMoneyAccount->handle($moneyAccount, $request->validated());

        return MoneyAccountResource::make(AccountBalances::for($workspace)->balanceOf($moneyAccount->refresh()));
    }

    public function archive(Request $request, Workspace $workspace, MoneyAccount $moneyAccount, ArchiveMoneyAccount $archiveMoneyAccount): JsonResponse|MoneyAccountResource
    {
        Gate::authorize('archive', $moneyAccount);

        try {
            $archiveMoneyAccount->handle($moneyAccount, $request->boolean('confirm_non_zero'));
        } catch (NonZeroBalance $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'non_zero_balance',
                'balance' => MoneyJson::of($exception->balance),
            ], 422);
        }

        return MoneyAccountResource::make(AccountBalances::for($workspace)->balanceOf($moneyAccount->refresh()));
    }

    public function restore(Workspace $workspace, MoneyAccount $moneyAccount, RestoreMoneyAccount $restoreMoneyAccount): MoneyAccountResource
    {
        Gate::authorize('archive', $moneyAccount);

        $restoreMoneyAccount->handle($moneyAccount);

        return MoneyAccountResource::make(AccountBalances::for($workspace)->balanceOf($moneyAccount->refresh()));
    }
}
