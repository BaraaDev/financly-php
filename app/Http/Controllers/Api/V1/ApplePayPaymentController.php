<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transactions\StoreApplePayPaymentRequest;
use App\Models\ApplePayPayment;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Money\MoneyFormatter;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Http\JsonResponse;

/**
 * Payments the iPhone's Shortcuts app reports right after Apple Pay is used (Settings › Apple Pay).
 * Each waits on the Apple Pay page until its owner picks the account and category it belongs to.
 */
class ApplePayPaymentController extends Controller
{
    /**
     * The message is written for the phone to show as a notification.
     */
    public function store(StoreApplePayPaymentRequest $request, Workspace $workspace): JsonResponse
    {
        $paid = $request->paid();

        $payment = ApplePayPayment::query()->create([
            'workspace_id' => $workspace->id,
            'number' => $paid->number,
            'currency' => $paid->currency,
            'merchant' => $request->validated('merchant'),
            'card' => $request->validated('card'),
            'paid_on' => Clock::today(),
            'created_by' => $request->user()->id,
        ]);

        $currency = $paid->currency ?? $workspace->base_currency;

        return response()->json([
            'id' => $payment->ulid,
            'message' => __('apple_pay.received', [
                'amount' => MoneyFormatter::number(Money::of($paid->number, $currency, roundingMode: RoundingMode::HalfEven)),
                'currency' => MoneyFormatter::currencyLabel($currency),
            ]),
        ], 201);
    }
}
