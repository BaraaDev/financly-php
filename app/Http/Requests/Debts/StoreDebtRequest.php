<?php

namespace App\Http\Requests\Debts;

use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\RatePeriod;
use App\Http\Requests\Transactions\StoreAttachmentRequest;
use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Rules\ValidMoney;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Debt::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...self::rulesFor($this->all()),
            'client_request_id' => ['required', 'uuid'],
            'documents' => ['nullable', 'array', 'max:5'],
            'documents.*' => StoreAttachmentRequest::FILE_RULES,
        ];
    }

    /**
     * Shared by the API request and App\Livewire\Debts\Form (data-model.md, debts).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, array<mixed>>
     */
    public static function rulesFor(array $input): array
    {
        $workspaceId = app(CurrentWorkspace::class)->workspace()?->id;
        $currency = is_string($input['currency'] ?? null) ? $input['currency'] : 'EGP';
        $fromAccount = ($input['origin'] ?? null) === DebtOrigin::AccountMovement->value;
        $account = $fromAccount && is_string($input['money_account'] ?? null)
            ? MoneyAccount::query()->where('ulid', $input['money_account'])->first()
            : null;
        $count = (int) ($input['installments_count'] ?? 1);
        $model = $input['interest_model'] ?? InterestModel::None->value;

        return [
            'direction' => ['required', Rule::enum(DebtDirection::class)],
            'party' => ['required', 'string', Rule::exists('parties', 'ulid')->where('workspace_id', $workspaceId)->whereNull('archived_at')],
            'title' => ['required', 'string', 'max:120'],
            'amount' => ['required', new ValidMoney($currency)],
            'currency' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
            'started_on' => ['required', 'date'],
            'due_on' => ['nullable', 'date', 'after_or_equal:started_on'],
            'origin' => ['required', Rule::enum(DebtOrigin::class)],
            'money_account' => $fromAccount
                ? ['required', 'string', Rule::exists('money_accounts', 'ulid')->where('workspace_id', $workspaceId)->whereNull('archived_at')]
                : ['nullable'],
            'account_amount' => $account !== null && $account->currency !== $currency
                ? ['required', new ValidMoney($account->currency)]
                : ['nullable'],
            'installments_count' => ['required', 'integer', 'min:1', 'max:360'],
            'frequency' => $count > 1 ? ['required', Rule::enum(InstallmentFrequency::class)] : ['nullable', Rule::enum(InstallmentFrequency::class)],
            'first_due_on' => ['nullable', 'date', 'after_or_equal:started_on'],
            'interest_model' => ['nullable', Rule::enum(InterestModel::class)],
            'interest_rate' => $model === InterestModel::Rate->value ? ['required', 'numeric', 'gt:0', 'max:1000'] : ['nullable'],
            'rate_period' => $model === InterestModel::Rate->value ? ['required', Rule::enum(RatePeriod::class)] : ['nullable'],
            'interest_method' => $model === InterestModel::Rate->value ? ['required', Rule::enum(InterestMethod::class)] : ['nullable'],
            'interest_amount' => $model === InterestModel::FixedAmount->value ? ['required', new ValidMoney($currency)] : ['nullable'],
            'reason' => ['nullable', 'string', 'max:160'],
            'repayment_method' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'schedule' => ['nullable', 'array', 'max:360'],
            'schedule.*.due_on' => ['required', 'date'],
            'schedule.*.principal' => ['required', 'numeric', 'min:0'],
            'schedule.*.interest' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
