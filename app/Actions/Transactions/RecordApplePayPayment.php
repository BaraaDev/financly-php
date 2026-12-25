<?php

namespace App\Actions\Transactions;

use App\Enums\TransactionKind;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Models\ApplePayPayment;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Money\ExchangeRates;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecordApplePayPayment
{
    /**
     * The only ability of a token made for the iPhone's Shortcuts app.
     */
    public const TOKEN_ABILITY = 'apple-pay:record';

    public function __construct(
        private RecordTransaction $recordTransaction,
        private ExchangeRates $rates,
    ) {}

    /**
     * Record a payment the iPhone reported as an expense from the account its owner picked, on the day it was paid.
     * A payment in another currency is converted at the workspace's rate on that day, and the note keeps the amount as paid.
     *
     * @throws MissingExchangeRate
     */
    public function handle(ApplePayPayment $payment, MoneyAccount $account, Category $category, User $actor): Transaction
    {
        $workspace = $payment->workspace;
        $paidOn = $payment->paid_on;
        $currency = $payment->currency ?? $account->currency;
        $amount = Money::of($payment->number, $currency, roundingMode: RoundingMode::HalfEven);
        $isForeign = $currency !== $account->currency;

        if ($isForeign) {
            $rate = $this->rates->latestOnOrBefore($workspace, $currency, $account->currency, $paidOn)
                ?? throw new MissingExchangeRate($currency, $account->currency, $paidOn->toDateString());

            $amount = $amount->convertedTo($account->currency, $rate->rate, roundingMode: RoundingMode::HalfEven);
        }

        return DB::transaction(function () use ($workspace, $payment, $paidOn, $amount, $account, $category, $isForeign, $currency, $actor): Transaction {
            $transaction = $this->recordTransaction->handle($workspace, new TransactionData(
                kind: TransactionKind::Expense,
                occurredOn: $paidOn,
                amount: $amount,
                moneyAccount: $account,
                category: $category,
                description: filled($payment->merchant) ? Str::squish($payment->merchant) : null,
                note: implode(' · ', array_filter(['Apple Pay', Str::squish((string) $payment->card), $isForeign ? "{$payment->number} {$currency}" : null])),
            ), $actor);

            $payment->transaction()->associate($transaction)->save();

            return $transaction;
        });
    }
}
