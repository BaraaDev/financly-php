<?php

namespace App\Http\Requests\Accounts;

use App\Enums\MoneyAccountKind;
use App\Models\MoneyAccount;
use App\Rules\ValidMoney;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMoneyAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', MoneyAccount::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::rulesFor($this->input('kind'), $this->input('currency'));
    }

    /**
     * Shared with App\Livewire\Forms\MoneyAccountForm so web and API validate the same way.
     *
     * @return array<string, array<mixed>>
     */
    public static function rulesFor(?string $kind, ?string $currency, bool $creating = true): array
    {
        $currencyCode = is_string($currency) && strlen($currency) === 3 ? $currency : 'EGP';
        $isCard = $kind === MoneyAccountKind::Card->value;

        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'institution' => ['nullable', 'string', 'max:120'],
            'low_balance' => $isCard ? ['nullable'] : ['nullable', new ValidMoney($currencyCode, allowZero: true)],
            'credit_limit' => $isCard ? ['nullable', new ValidMoney($currencyCode, allowZero: true)] : ['nullable'],
            'payment_day' => $isCard ? ['nullable', 'integer', 'between:1,31'] : ['nullable'],
        ];

        if ($creating) {
            $rules += [
                'kind' => ['required', Rule::enum(MoneyAccountKind::class)],
                'currency' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
                'opening_balance' => ['nullable', new ValidMoney($currencyCode, allowZero: true)],
                'opened_on' => ['nullable', 'date'],
            ];
        }

        return $rules;
    }
}
