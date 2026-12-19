<?php

namespace App\Livewire\Forms;

use App\Http\Requests\Accounts\StoreMoneyAccountRequest;
use App\Models\MoneyAccount;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Livewire\Form;

class MoneyAccountForm extends Form
{
    public string $kind = 'bank';

    public string $name = '';

    public ?string $institution = null;

    public string $currency = 'EGP';

    public ?string $opening_balance = null;

    public ?string $low_balance = null;

    public ?string $credit_limit = null;

    public ?int $payment_day = null;

    public ?string $opened_on = null;

    public ?int $editingId = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return StoreMoneyAccountRequest::rulesFor($this->kind, $this->currency, creating: $this->editingId === null);
    }

    public function fillFrom(MoneyAccount $account): void
    {
        $this->editingId = $account->id;
        $this->kind = $account->kind->value;
        $this->name = $account->name;
        $this->institution = $account->institution;
        $this->currency = $account->currency;
        $this->opening_balance = null;
        $this->low_balance = self::plain($account->low_balance);
        $this->credit_limit = self::plain($account->credit_limit);
        $this->payment_day = $account->payment_day;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $isCard = $this->kind === 'card';

        return array_filter([
            'kind' => $this->kind,
            'name' => $this->name,
            'institution' => $this->institution,
            'currency' => $this->currency,
            'opening_balance' => $this->opening_balance,
            'low_balance' => $isCard ? null : $this->low_balance,
            'credit_limit' => $isCard ? $this->credit_limit : null,
            'payment_day' => $isCard ? $this->payment_day : null,
            'opened_on' => $this->opened_on,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private static function plain(?Money $money): ?string
    {
        return $money === null ? null : str_replace(',', '', MoneyFormatter::number($money));
    }
}
