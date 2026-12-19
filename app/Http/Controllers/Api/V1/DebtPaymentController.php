<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Debts\DebtData;
use App\Actions\Debts\DeleteDebtPayment;
use App\Actions\Debts\RecordDebtPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Debts\StoreDebtPaymentRequest;
use App\Http\Resources\DebtPaymentResource;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class DebtPaymentController extends Controller
{
    /**
     * Safe to retry: the same client_request_id returns the first payment with 200 (SC-005).
     */
    public function store(StoreDebtPaymentRequest $request, Workspace $workspace, Debt $debt, RecordDebtPayment $recordDebtPayment): JsonResponse
    {
        $account = MoneyAccount::query()->where('ulid', $request->validated('money_account'))->firstOrFail();
        $accountAmount = $request->validated('account_amount');

        $payment = $recordDebtPayment->handle(
            $debt,
            Money::of(DebtData::plain($request->validated('amount')), $debt->currency),
            CarbonImmutable::parse($request->validated('paid_on')),
            $account,
            $accountAmount !== null && $account->currency !== $debt->currency ? Money::of(DebtData::plain($accountAmount), $account->currency) : null,
            $request->validated('note'),
            $request->user(),
            $request->validated('client_request_id'),
        );

        $response = DebtPaymentResource::make($payment->load('moneyAccount'))->response();

        return $payment->wasRecentlyCreated
            ? $response->setStatusCode(201)
            : $response->setStatusCode(200)->header('Idempotent-Replayed', 'true');
    }

    public function destroy(Request $request, Workspace $workspace, DebtPayment $payment, DeleteDebtPayment $deleteDebtPayment): Response
    {
        Gate::authorize('pay', $payment->debt);

        $deleteDebtPayment->handle($payment, $request->user());

        return response()->noContent();
    }
}
