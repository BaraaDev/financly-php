<?php

namespace App\Http\Requests\Transactions;

use App\Enums\RecurrenceEnd;
use App\Enums\RecurrenceFrequency;
use App\Enums\RecurrenceMode;
use App\Enums\TransactionKind;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Rules\ValidMoney;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Transaction::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $key = $this->input('client_request_id');
        $replay = Str::isUuid($key) && Transaction::withTrashed()->where('workspace_id', $this->route('workspace')->id)->where('client_request_id', $key)->exists();

        return [
            ...self::rulesFor($this->all(), $replay),
            'repeat' => [$this->input('kind') === TransactionKind::Transfer->value ? 'prohibited' : 'nullable', 'array'],
            ...($this->filled('repeat') ? self::repeatRules('repeat.', 'occurred_on', keyed: true) : []),
            'client_request_id' => ['required', 'uuid'],
            'currency' => ['nullable', 'string', 'size:3', Rule::in([$this->accountCurrency($this->input('money_account'))])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['currency.in' => __('transactions.errors.currency_mismatch', ['currency' => $this->accountCurrency($this->input('money_account'))])];
    }

    /**
     * Shared by the API requests and App\Livewire\Forms\TransactionForm (data-model.md, transactions).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, array<mixed>>
     */
    public static function rulesFor(array $input, bool $replay = false): array
    {
        $workspaceId = app(CurrentWorkspace::class)->workspace()?->id;
        $kind = TransactionKind::tryFrom((string) ($input['kind'] ?? ''));
        $isTransfer = $kind === TransactionKind::Transfer;
        $source = self::account($input['money_account'] ?? null);
        $destination = self::account($input['to_money_account'] ?? null);
        $differentCurrencies = $isTransfer && $source !== null && $destination !== null && $source->currency !== $destination->currency;

        $activeAccount = Rule::exists('money_accounts', 'ulid')->where('workspace_id', $workspaceId)->unless($replay, fn ($rule) => $rule->whereNull('archived_at'));

        return [
            'kind' => ['required', Rule::enum(TransactionKind::class)],
            'occurred_on' => ['required', 'date'],
            'money_account' => ['required', 'string', $activeAccount],
            'amount' => ['required', new ValidMoney($source?->currency ?? 'EGP')],
            'category' => $isTransfer
                ? ['nullable']
                : ['required', 'string', Rule::exists('categories', 'ulid')
                    ->where('workspace_id', $workspaceId)
                    ->unless($replay, fn ($rule) => $rule->whereNull('archived_at')->where('kind', $kind?->categoryKind()?->value))],
            'party' => ['nullable', 'string', Rule::exists('parties', 'ulid')->where('workspace_id', $workspaceId)],
            'description' => ['nullable', 'string', 'max:160'],
            'note' => ['nullable', 'string', 'max:2000'],
            'to_money_account' => $isTransfer
                ? ['required', 'string', 'different:money_account', $activeAccount]
                : ['nullable'],
            'to_amount' => $differentCurrencies
                ? ['required', new ValidMoney($destination->currency)]
                : ['nullable', new ValidMoney($source?->currency ?? 'EGP', allowZero: true)],
        ];
    }

    /**
     * Rules for repeating an income or expense (FR-021). The web form uses flat "repeat_" names, the API a "repeat" object.
     *
     * @return array<string, array<mixed>>
     */
    public static function repeatRules(string $prefix, string $startField, bool $keyed = false): array
    {
        $max = $keyed ? 'max_occurrences' : 'max';

        return [
            $prefix.'frequency' => ['required', Rule::enum(RecurrenceFrequency::class)],
            $prefix.'interval' => ['nullable', 'integer', 'between:1,365'],
            $prefix.'end_mode' => ['required', Rule::enum(RecurrenceEnd::class)],
            $prefix.'ends_on' => ['nullable', 'required_if:'.$prefix.'end_mode,'.RecurrenceEnd::OnDate->value, 'date', 'after:'.$startField],
            $prefix.$max => ['nullable', 'required_if:'.$prefix.'end_mode,'.RecurrenceEnd::AfterCount->value, 'integer', 'between:2,1000'],
            $prefix.'mode' => ['required', Rule::enum(RecurrenceMode::class)],
        ];
    }

    private static function account(mixed $ulid): ?MoneyAccount
    {
        return is_string($ulid) && $ulid !== '' ? MoneyAccount::query()->where('ulid', $ulid)->first() : null;
    }

    private function accountCurrency(mixed $ulid): ?string
    {
        return self::account($ulid)?->currency;
    }
}
