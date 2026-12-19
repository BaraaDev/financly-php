<?php

namespace App\Http\Requests\Debts;

use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\RatePeriod;
use App\Rules\ValidMoney;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RescheduleDebtRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('pay', $this->route('debt'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::rulesFor($this->all(), $this->route('debt')->currency);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, array<mixed>>
     */
    public static function rulesFor(array $input, string $currency): array
    {
        $count = (int) ($input['installments_count'] ?? 1);
        $model = $input['interest_model'] ?? null;

        return [
            'installments_count' => ['required', 'integer', 'min:1', 'max:360'],
            'frequency' => $count > 1 ? ['required', Rule::enum(InstallmentFrequency::class)] : ['nullable'],
            'first_due_on' => ['required', 'date'],
            'interest_model' => ['nullable', Rule::enum(InterestModel::class)],
            'interest_rate' => $model === InterestModel::Rate->value ? ['required', 'numeric', 'gt:0', 'max:1000'] : ['nullable'],
            'rate_period' => $model === InterestModel::Rate->value ? ['required', Rule::enum(RatePeriod::class)] : ['nullable'],
            'interest_method' => $model === InterestModel::Rate->value ? ['required', Rule::enum(InterestMethod::class)] : ['nullable'],
            'interest_amount' => $model === InterestModel::FixedAmount->value ? ['required', new ValidMoney($currency)] : ['nullable'],
        ];
    }
}
