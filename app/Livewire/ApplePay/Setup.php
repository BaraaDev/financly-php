<?php

namespace App\Livewire\ApplePay;

use App\Actions\Transactions\RecordApplePayPayment;
use App\Enums\CategoryKind;
use App\Http\Requests\Transactions\StoreApplePayPaymentRequest;
use App\Ledger\Exceptions\LedgerException;
use App\Models\ApplePayPayment;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Money\MoneyFormatter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Links Apple Pay to the workspace: issues the address and the token the iPhone's Shortcuts app sends each payment to,
 * and lists the payments that arrived until their owner picks the account and category each belongs to.
 * A link is revoked with its token, under Settings › Security.
 */
class Setup extends Component
{
    public Workspace $workspace;

    /**
     * The account and category picked for each pending payment, by its ulid.
     *
     * @var array<string, array{account?: string, category?: string}>
     */
    public array $choices = [];

    public ?string $url = null;

    public ?string $token = null;

    public function mount(): void
    {
        $this->authorize('create', Transaction::class);
    }

    /**
     * Issue a token that can only send Apple Pay payments, and the workspace's address for them.
     */
    public function createLink(): void
    {
        $this->authorize('create', Transaction::class);

        $this->token = Auth::user()->createToken('Apple Pay', [RecordApplePayPayment::TOKEN_ABILITY])->plainTextToken;
        $this->url = route('api.v1.apple-pay.store', $this->workspace);
    }

    /**
     * Record a pending payment as an expense from the account and category picked for it.
     */
    public function assign(string $ulid, RecordApplePayPayment $recordPayment): void
    {
        $this->authorize('create', Transaction::class);

        $payment = ApplePayPayment::query()->pending()->where('ulid', $ulid)->firstOrFail();
        $prefix = "choices.{$ulid}";

        $picked = $this->validate(
            collect(StoreApplePayPaymentRequest::linkRules())->mapWithKeys(fn (array $rules, string $field): array => ["{$prefix}.{$field}" => $rules])->all(),
            attributes: collect(StoreApplePayPaymentRequest::fieldNames())->mapWithKeys(fn (string $name, string $field): array => ["{$prefix}.{$field}" => $name])->all(),
        )['choices'][$ulid];

        try {
            $transaction = $recordPayment->handle(
                $payment,
                MoneyAccount::query()->where('ulid', $picked['account'])->firstOrFail(),
                Category::query()->where('ulid', $picked['category'])->firstOrFail(),
                Auth::user(),
            );
        } catch (LedgerException $exception) {
            $this->addError("{$prefix}.account", $exception->getMessage());

            return;
        }

        unset($this->choices[$ulid], $this->pending);
        $this->dispatch('transaction-saved');
        $this->dispatch('toast', message: __('apple_pay.recorded', [
            'amount' => MoneyFormatter::number($transaction->amount),
            'currency' => MoneyFormatter::currencyLabel($transaction->currency),
            'description' => $transaction->description,
        ]));
    }

    /**
     * Drop a pending payment that should not become an expense, such as a refund or a duplicate.
     */
    public function dismiss(string $ulid): void
    {
        $this->authorize('create', Transaction::class);

        ApplePayPayment::query()->pending()->where('ulid', $ulid)->firstOrFail()->delete();

        unset($this->choices[$ulid], $this->pending);
        $this->dispatch('toast', message: __('apple_pay.dismissed'));
    }

    /**
     * Payments waiting for an account, newest first.
     *
     * @return Collection<int, ApplePayPayment>
     */
    #[Computed]
    public function pending(): Collection
    {
        return ApplePayPayment::query()->pending()->latest('paid_on')->latest('id')->get();
    }

    /**
     * @return Collection<int, MoneyAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return MoneyAccount::query()->active()->ordered()->get();
    }

    /**
     * Expense categories, each main one followed by its sub-categories.
     *
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        $categories = Category::query()->active()->ofKind(CategoryKind::Expense)->orderBy('sort_order')->orderBy('id')->get();

        return $categories->whereNull('parent_id')
            ->flatMap(fn (Category $main): Collection => collect([$main])->merge($categories->where('parent_id', $main->id)))
            ->values();
    }

    public function render(): View
    {
        return view('livewire.apple-pay.setup')->title(__('apple_pay.title'));
    }
}
