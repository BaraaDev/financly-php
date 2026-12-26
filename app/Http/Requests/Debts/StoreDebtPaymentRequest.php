<?php

namespace App\Http\Requests\Debts;

use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Rules\ValidMoney;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreDebtPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('debt'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $key = $this->input('client_request_id');
        $replay = Str::isUuid($key) && DebtPayment::withTrashed()->where('workspace_id', $this->route('workspace')->id)->where('client_request_id', $key)->exists();

        return [
            ...self::rulesFor($this->route('debt'), $this->all(), $replay),
            'client_request_id' => ['required', 'uuid'],
        ];
    }

    /**
     * Shared by the API request and App\Livewire\Debts\PaymentForm. "More than what is left" is refused by the allocator, with the amount left.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, array<mixed>>
     */
    public static function rulesFor(Debt $debt, array $input, bool $replay = false): array
    {
        $workspaceId = app(CurrentWorkspace::class)->workspace()?->id;
        $account = is_string($input['money_account'] ?? null) ? MoneyAccount::query()->where('ulid', $input['money_account'])->first() : null;

        return [
            'amount' => ['required', new ValidMoney($debt->currency)],
            'paid_on' => ['required', 'date'],
            'money_account' => ['required', 'string', Rule::exists('money_accounts', 'ulid')->where('workspace_id', $workspaceId)->unless($replay, fn ($rule) => $rule->whereNull('archived_at'))],
            'account_amount' => $account !== null && $account->currency !== $debt->currency
                ? ['required', new ValidMoney($account->currency)]
                : ['nullable', new ValidMoney($debt->currency, allowZero: true)],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
