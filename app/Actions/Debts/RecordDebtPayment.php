<?php

namespace App\Actions\Debts;

use App\Enums\DebtPaymentKind;
use App\Ledger\LedgerPoster;
use App\Ledger\Rules\DebtPostingRule;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Support\Finance\PaymentAllocator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordDebtPayment
{
    public function __construct(
        private LedgerPoster $poster,
        private DebtPostingRule $rule,
    ) {}

    /**
     * Record money received or paid, settle installments oldest first (interest before principal) and post it (FR-006, FR-007).
     * Repeating a client request id returns the first payment (SC-005).
     */
    public function handle(
        Debt $debt,
        Money $amount,
        CarbonImmutable $paidOn,
        MoneyAccount $account,
        ?Money $accountAmount = null,
        ?string $note = null,
        ?User $actor = null,
        ?string $clientRequestId = null,
    ): DebtPayment {
        if ($clientRequestId !== null && ($existing = $this->findByRequestId($debt, $clientRequestId)) !== null) {
            return $existing;
        }

        if ($debt->isClosed()) {
            throw ValidationException::withMessages(['debt' => __('debts.errors.closed')]);
        }

        try {
            return DB::transaction(function () use ($debt, $amount, $paidOn, $account, $accountAmount, $note, $actor, $clientRequestId): DebtPayment {
                $current = self::lock($debt);
                $allocations = PaymentAllocator::allocate($current, $amount->getMinorAmount()->toInt());

                $payment = DebtPayment::query()->create([
                    'workspace_id' => $current->workspace_id,
                    'debt_id' => $current->id,
                    'kind' => DebtPaymentKind::Payment,
                    'paid_on' => $paidOn->toDateString(),
                    'amount_minor' => $amount->getMinorAmount()->toInt(),
                    'currency' => $current->currency,
                    'money_account_id' => $account->id,
                    'account_amount_minor' => $account->currency !== $current->currency ? $accountAmount?->getMinorAmount()->toInt() : null,
                    'note' => $note,
                    'client_request_id' => $clientRequestId,
                    'created_by' => $actor?->id,
                ]);

                self::store($payment, $allocations);

                $entry = $this->poster->post($this->rule->payment(
                    $payment->setRelation('debt', $current),
                    array_sum(array_column($allocations, 'principal_minor')),
                    array_sum(array_column($allocations, 'interest_minor')),
                    $actor,
                ));
                $payment->forceFill(['journal_entry_id' => $entry->id])->saveQuietly();

                return $payment;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $clientRequestId !== null
                ? $this->findByRequestId($debt, $clientRequestId) ?? throw $exception
                : throw $exception;
        }
    }

    /**
     * Lock the debt row and reload its current schedule, so two payments cannot settle the same amount.
     */
    public static function lock(Debt $debt): Debt
    {
        $current = Debt::query()->withoutGlobalScope('workspace')->lockForUpdate()->findOrFail($debt->id);

        return $current->load(['installments', 'party', 'workspace', 'moneyAccount']);
    }

    /**
     * Save the allocations and move them onto the installments' paid or forgiven amounts.
     *
     * @param  list<array{installment: DebtInstallment, principal_minor: int, interest_minor: int}>  $allocations
     */
    public static function store(DebtPayment $payment, array $allocations): void
    {
        $forgiven = $payment->kind !== DebtPaymentKind::Payment;

        foreach ($allocations as $allocation) {
            $payment->allocations()->create([
                'debt_installment_id' => $allocation['installment']->id,
                'principal_minor' => $allocation['principal_minor'],
                'interest_minor' => $allocation['interest_minor'],
            ]);

            $allocation['installment']->increment($forgiven ? 'forgiven_minor' : 'paid_principal_minor', $allocation['principal_minor']);
            $allocation['installment']->increment($forgiven ? 'forgiven_interest_minor' : 'paid_interest_minor', $allocation['interest_minor']);
        }
    }

    private function findByRequestId(Debt $debt, string $clientRequestId): ?DebtPayment
    {
        return DebtPayment::query()
            ->withoutGlobalScope('workspace')
            ->withTrashed()
            ->where('workspace_id', $debt->workspace_id)
            ->where('client_request_id', $clientRequestId)
            ->first();
    }
}
