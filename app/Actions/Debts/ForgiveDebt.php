<?php

namespace App\Actions\Debts;

use App\Enums\DebtPaymentKind;
use App\Ledger\LedgerPoster;
use App\Ledger\Rules\DebtPostingRule;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\User;
use App\Support\Finance\PaymentAllocator;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ForgiveDebt
{
    public function __construct(
        private LedgerPoster $poster,
        private DebtPostingRule $rule,
    ) {}

    /**
     * Forgive part or all of the principal still owed (FR-009). Owed to me it is a bad debt; owed by me it is other income.
     */
    public function handle(Debt $debt, Money $amount, CarbonImmutable $on, ?string $note = null, ?User $actor = null): DebtPayment
    {
        return DB::transaction(fn (): DebtPayment => $this->record(
            RecordDebtPayment::lock($debt),
            $amount->getMinorAmount()->toInt(),
            DebtPaymentKind::Forgiveness,
            $on,
            $note,
            $actor,
        ));
    }

    /**
     * Forgive principal on a locked debt and post it; shared with settlement and write-off.
     */
    public function record(Debt $current, int $principalMinor, DebtPaymentKind $kind, CarbonImmutable $on, ?string $note, ?User $actor): DebtPayment
    {
        $allocations = PaymentAllocator::forgive($current, $principalMinor);

        $payment = DebtPayment::query()->create([
            'workspace_id' => $current->workspace_id,
            'debt_id' => $current->id,
            'kind' => $kind,
            'paid_on' => $on->toDateString(),
            'amount_minor' => $principalMinor,
            'currency' => $current->currency,
            'note' => $note,
            'created_by' => $actor?->id,
        ]);

        RecordDebtPayment::store($payment, $allocations);

        $entry = $this->poster->post($this->rule->forgiveness($payment->setRelation('debt', $current), $actor));
        $payment->forceFill(['journal_entry_id' => $entry->id])->saveQuietly();

        return $payment;
    }
}
