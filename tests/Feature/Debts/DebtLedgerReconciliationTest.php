<?php

use App\Actions\Debts\DeleteDebtPayment;
use App\Actions\Debts\ForgiveDebt;
use App\Actions\Debts\RescheduleDebt;
use App\Actions\Debts\SettleDebt;
use App\Actions\Debts\WriteOffDebt;
use App\Enums\DebtDirection;
use App\Enums\DebtPaymentKind;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\RatePeriod;
use App\Ledger\LedgerPoster;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

it('keeps debt totals equal to the ledger through a random run of every debt action', function (int $seed) {
    mt_srand($seed);
    $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00', 'Africa/Cairo'));
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $parties = Party::factory()->for($workspace)->count(3)->create();
    $on = CarbonImmutable::parse('2026-11-15');

    foreach (range(1, 6) as $index) {
        lend(
            $workspace,
            $parties[$index % 3],
            (string) mt_rand(500, 20000).'.'.str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT),
            $index % 2 === 0 ? $nbe : null,
            $index % 3 === 0 ? DebtDirection::IOwe : DebtDirection::OwedToMe,
            installments: mt_rand(1, 8),
            interest: $index % 2 === 0 ? InterestTerms::rate(mt_rand(5, 25), RatePeriod::Yearly, $index % 4 === 0 ? InterestMethod::ReducingBalance : InterestMethod::Simple) : null,
        );
    }

    foreach (range(1, 40) as $step) {
        $debt = Debt::query()->withoutGlobalScopes()->whereNull('closed_reason')->inRandomOrder()->first()?->load('installments', 'payments');

        if ($debt === null) {
            break;
        }

        $remaining = $debt->remaining()->getMinorAmount()->toInt();
        $principal = $debt->remainingPrincipal()->getMinorAmount()->toInt();

        try {
            match (mt_rand(1, 7)) {
                1, 2 => $remaining > 0 ? payDebt($debt, (string) Money::ofMinor(mt_rand(1, $remaining), $debt->currency)->getAmount(), $nbe, $on->toDateString()) : null,
                3 => ($payment = DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->latest('id')->first()) ? app(DeleteDebtPayment::class)->handle($payment) : null,
                4 => $principal > 0 ? app(ForgiveDebt::class)->handle($debt, Money::ofMinor(mt_rand(1, $principal), $debt->currency), $on) : null,
                5 => app(SettleDebt::class)->handle($debt, Money::ofMinor(intdiv($remaining, 2), $debt->currency), $on, $nbe),
                6 => $debt->direction->isOwedToMe() && $principal > 0 ? app(WriteOffDebt::class)->handle($debt, $on) : null,
                7 => $principal > 0 ? app(RescheduleDebt::class)->handle($debt, mt_rand(1, 5), InstallmentFrequency::Monthly, $on->addMonth()) : null,
            };
        } catch (ValidationException) {
            // A refused action (for example deleting a payment on rescheduled installments) changes nothing.
        }

        foreach ($parties as $party) {
            foreach ([DebtDirection::OwedToMe, DebtDirection::IOwe] as $direction) {
                $expected = Debt::query()->withoutGlobalScopes()->where('party_id', $party->id)->where('direction', $direction)->with('installments')->get()
                    ->sum(fn (Debt $open): int => $open->remainingPrincipal()->getMinorAmount()->toInt());
                $ledger = ledgerBalance($workspace, $direction === DebtDirection::OwedToMe ? 'receivables' : 'payables', $party);

                expect($direction === DebtDirection::OwedToMe ? $ledger : -$ledger)->toBe($expected, "step {$step}, party {$party->id}, {$direction->value}");
            }
        }
    }

    expect(app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2030-01-01'))->isBalanced())->toBeTrue()
        ->and(DebtPayment::query()->withoutGlobalScopes()->where('kind', DebtPaymentKind::Payment)->count())->toBeGreaterThan(0);
})->with([7, 42, 2026]);
