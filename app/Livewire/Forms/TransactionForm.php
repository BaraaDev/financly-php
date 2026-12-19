<?php

namespace App\Livewire\Forms;

use App\Http\Requests\Transactions\StoreAttachmentRequest;
use App\Http\Requests\Transactions\StoreTransactionRequest;
use App\Models\Transaction;
use App\Support\Finance\Clock;
use Illuminate\Support\Str;
use Livewire\Form;

class TransactionForm extends Form
{
    public string $kind = 'expense';

    public string $amount = '';

    public string $money_account = '';

    public ?string $category = null;

    public string $occurred_on = '';

    public ?string $party = null;

    public ?string $description = null;

    public ?string $note = null;

    public ?string $to_money_account = null;

    public ?string $to_amount = null;

    public string $client_request_id = '';

    public ?string $editing = null;

    public int $version = 1;

    /** @var array<int, mixed> */
    public array $attachments = [];

    public bool $repeat = false;

    public string $repeat_frequency = 'monthly';

    public int $repeat_interval = 1;

    public string $repeat_end_mode = 'never';

    public ?string $repeat_ends_on = null;

    public ?int $repeat_max = null;

    public string $repeat_mode = 'automatic';

    public ?int $occurrence = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $repeats = $this->repeat && $this->kind !== 'transfer' && $this->editing === null && $this->occurrence === null;

        return [
            ...StoreTransactionRequest::rulesFor($this->all()),
            'attachments' => ['array', 'max:5'],
            'attachments.*' => StoreAttachmentRequest::FILE_RULES,
            ...($repeats ? StoreTransactionRequest::repeatRules('repeat_', 'occurred_on') : []),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'amount' => __('transactions.amount'),
            'category' => __('transactions.category'),
            'money_account' => __('transactions.account'),
            'to_money_account' => __('transactions.to_account'),
            'to_amount' => __('transactions.amount_received'),
        ];
    }

    public function start(string $kind = 'expense', ?string $moneyAccount = null): void
    {
        $this->reset();
        $this->kind = $kind;
        $this->money_account = $moneyAccount ?? '';
        $this->occurred_on = Clock::today()->toDateString();
        $this->client_request_id = (string) Str::uuid();
    }

    public function fillFrom(Transaction $transaction): void
    {
        $this->reset();
        $this->editing = $transaction->ulid;
        $this->version = $transaction->version;
        $this->kind = $transaction->kind->value;
        $this->amount = (string) $transaction->amount->getAmount();
        $this->money_account = $transaction->moneyAccount->ulid;
        $this->category = $transaction->category?->ulid;
        $this->occurred_on = $transaction->occurred_on->toDateString();
        $this->party = $transaction->party?->ulid;
        $this->description = $transaction->description;
        $this->note = $transaction->note;
        $this->to_money_account = $transaction->toMoneyAccount?->ulid;
        $this->to_amount = $transaction->to_amount ? (string) $transaction->to_amount->getAmount() : null;
    }

    /**
     * Prefill from a recurring rule's waiting entry, to edit it before confirming (FR-023).
     *
     * @param  array<string, mixed>  $template
     */
    public function fillFromOccurrence(int $occurrence, array $template, string $dueOn): void
    {
        $this->start($template['kind'], $template['money_account']);
        $this->occurrence = $occurrence;
        $this->amount = (string) $template['amount'];
        $this->category = $template['category'];
        $this->party = $template['party'] ?? null;
        $this->description = $template['description'] ?? null;
        $this->note = $template['note'] ?? null;
        $this->occurred_on = $dueOn;
    }

    /**
     * The validated values the actions take, without the uploads.
     *
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->only(['kind', 'amount', 'money_account', 'category', 'occurred_on', 'party', 'description', 'note', 'to_money_account', 'to_amount']);
    }

    public function repeats(): bool
    {
        return $this->repeat && $this->kind !== 'transfer' && $this->editing === null && $this->occurrence === null;
    }

    /**
     * @return array{frequency: string, interval: int, end_mode: string, ends_on: ?string, max_occurrences: ?int, mode: string}
     */
    public function repeatPayload(): array
    {
        return [
            'frequency' => $this->repeat_frequency,
            'interval' => $this->repeat_interval,
            'end_mode' => $this->repeat_end_mode,
            'ends_on' => $this->repeat_ends_on,
            'max_occurrences' => $this->repeat_max,
            'mode' => $this->repeat_mode,
        ];
    }
}
