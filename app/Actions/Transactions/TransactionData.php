<?php

namespace App\Actions\Transactions;

use App\Enums\TransactionKind;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Party;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Validated input for recording or correcting a transaction, with references resolved to models.
 */
final readonly class TransactionData
{
    public function __construct(
        public TransactionKind $kind,
        public CarbonImmutable $occurredOn,
        public Money $amount,
        public MoneyAccount $moneyAccount,
        public ?Category $category = null,
        public ?Party $party = null,
        public ?string $description = null,
        public ?string $note = null,
        public ?MoneyAccount $toMoneyAccount = null,
        public ?Money $toAmount = null,
    ) {}

    /**
     * Build from validated input that references records by ulid (Form Requests and the Livewire form).
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        $kind = TransactionKind::from($input['kind']);
        $account = MoneyAccount::query()->where('ulid', $input['money_account'])->firstOrFail();
        $destination = $kind === TransactionKind::Transfer && filled($input['to_money_account'] ?? null)
            ? MoneyAccount::query()->where('ulid', $input['to_money_account'])->firstOrFail()
            : null;
        $amount = Money::of(self::plain($input['amount']), $account->currency);

        $toAmount = null;

        if ($destination !== null) {
            $toAmount = $destination->currency === $account->currency || blank($input['to_amount'] ?? null)
                ? Money::of($amount->getAmount(), $destination->currency)
                : Money::of(self::plain($input['to_amount']), $destination->currency);
        }

        return new self(
            kind: $kind,
            occurredOn: CarbonImmutable::parse($input['occurred_on']),
            amount: $amount,
            moneyAccount: $account,
            category: $kind !== TransactionKind::Transfer && filled($input['category'] ?? null)
                ? Category::query()->where('ulid', $input['category'])->firstOrFail()
                : null,
            party: filled($input['party'] ?? null) ? Party::query()->where('ulid', $input['party'])->firstOrFail() : null,
            description: filled($input['description'] ?? null) ? trim($input['description']) : null,
            note: filled($input['note'] ?? null) ? $input['note'] : null,
            toMoneyAccount: $destination,
            toAmount: $toAmount,
        );
    }

    /**
     * The attributes this input sets on a transaction row.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'kind' => $this->kind,
            'occurred_on' => $this->occurredOn->toDateString(),
            'amount_minor' => $this->amount->getMinorAmount()->toInt(),
            'currency' => $this->amount->getCurrency()->getCurrencyCode(),
            'money_account_id' => $this->moneyAccount->id,
            'to_money_account_id' => $this->toMoneyAccount?->id,
            'to_amount_minor' => $this->toAmount?->getMinorAmount()->toInt(),
            'to_currency' => $this->toAmount?->getCurrency()->getCurrencyCode(),
            'category_id' => $this->category?->id,
            'party_id' => $this->party?->id,
            'description' => mb_substr($this->description ?? $this->defaultDescription(), 0, 160),
            'note' => $this->note,
        ];
    }

    private function defaultDescription(): string
    {
        if ($this->kind === TransactionKind::Transfer) {
            return __('transactions.default_transfer_description', ['account' => $this->toMoneyAccount?->name]);
        }

        return $this->category?->name() ?? $this->kind->label();
    }

    private static function plain(string|int $amount): string
    {
        return str_replace([',', ' '], '', (string) $amount);
    }
}
