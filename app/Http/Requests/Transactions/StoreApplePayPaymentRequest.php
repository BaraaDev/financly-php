<?php

namespace App\Http\Requests\Transactions;

use App\Actions\Transactions\RecordApplePayPayment;
use App\Enums\CategoryKind;
use App\Models\Transaction;
use App\Support\CurrentWorkspace;
use App\Support\Money\WalletAmount;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreApplePayPaymentRequest extends FormRequest
{
    /**
     * Only a token made for Apple Pay, held by a member who may record transactions.
     */
    public function authorize(): bool
    {
        return $this->user()->tokenCan(RecordApplePayPayment::TOKEN_ABILITY)
            && $this->user()->can('create', Transaction::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', function (string $attribute, mixed $value, Closure $fail): void {
                $paid = $this->paid();

                if ($paid === null) {
                    $fail('validation.money.invalid')->translate();
                } elseif (BigDecimal::of($paid->number)->isZero()) {
                    $fail('validation.money.positive')->translate();
                }
            }],
            'merchant' => ['nullable', 'string', 'max:255'],
            'card' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The account a pending payment is paid from and the expense category it is recorded under.
     * Used by App\Livewire\ApplePay\Setup when its owner places a payment that arrived.
     *
     * @return array<string, array<mixed>>
     */
    public static function linkRules(): array
    {
        $workspaceId = app(CurrentWorkspace::class)->workspace()?->id;

        return [
            'account' => ['required', 'string', Rule::exists('money_accounts', 'ulid')->where('workspace_id', $workspaceId)->whereNull('archived_at')],
            'category' => ['required', 'string', Rule::exists('categories', 'ulid')
                ->where('workspace_id', $workspaceId)
                ->whereNull('archived_at')
                ->where('kind', CategoryKind::Expense->value)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return self::fieldNames();
    }

    /**
     * What validation messages call each field, in the current language.
     *
     * @return array<string, string>
     */
    public static function fieldNames(): array
    {
        return [
            'account' => __('apple_pay.account'),
            'category' => __('apple_pay.category'),
            'amount' => __('apple_pay.amount'),
        ];
    }

    /**
     * The amount as the phone wrote it, or null when it holds no usable number.
     * Without a currency sign it stays in no currency until the account is picked; the base currency only guides how its separators read.
     */
    public function paid(): ?WalletAmount
    {
        return once(function (): ?WalletAmount {
            $amount = $this->input('amount');

            return is_string($amount) || is_int($amount) || is_float($amount)
                ? WalletAmount::parse((string) $amount, $this->route('workspace')->base_currency)
                : null;
        });
    }
}
