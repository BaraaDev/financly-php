<?php

namespace App\Livewire\Ledger;

use App\Ledger\ChartOfAccounts\AccountTree;
use App\Ledger\ChartOfAccounts\ExtendedCategories;
use App\Ledger\ChartOfAccounts\ExtendedChart;
use App\Ledger\LedgerPoster;
use App\Models\Category;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Chart of accounts as a tree of group accounts and the accounts under them, each with its balance (FR-029).
 * Accounts with entries are archived, never deleted.
 */
class ChartOfAccounts extends Component
{
    public Workspace $workspace;

    public string $code = '';

    public string $name_ar = '';

    public string $name_en = '';

    public ?int $parent_id = null;

    public bool $is_group = false;

    public function mount(): void
    {
        $this->authorize('viewAny', LedgerAccount::class);
    }

    public function save(): void
    {
        $this->authorize('manage', LedgerAccount::class);

        $validated = $this->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('ledger_accounts')->where('workspace_id', $this->workspace->id)],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'parent_id' => ['required', 'integer', Rule::exists('ledger_accounts', 'id')
                ->where('workspace_id', $this->workspace->id)
                ->where('is_postable', false)
                ->whereNull('archived_at')],
            'is_group' => ['boolean'],
        ]);

        $parent = LedgerAccount::query()->findOrFail($validated['parent_id']);

        LedgerAccount::query()->create([
            'workspace_id' => $this->workspace->id,
            'code' => $validated['code'],
            'name_ar' => $validated['name_ar'],
            'name_en' => $validated['name_en'],
            'type' => $parent->type,
            'parent_id' => $parent->id,
            'is_postable' => ! $validated['is_group'],
        ]);

        $this->reset('code', 'name_ar', 'name_en', 'parent_id', 'is_group');
        $this->dispatch('toast', message: __('ledger_ui.account_saved'));
    }

    public function installExtendedChart(): void
    {
        $this->authorize('manage', LedgerAccount::class);

        $added = ExtendedChart::install($this->workspace);
        $linked = ExtendedCategories::apply($this->workspace);

        $this->dispatch('toast', message: $added > 0
            ? __('ledger_ui.extended_chart_installed', ['count' => $added])
            : __('ledger_ui.extended_categories_linked', ['count' => $linked]));
    }

    public function archive(int $accountId): void
    {
        $account = LedgerAccount::query()->findOrFail($accountId);
        $this->authorize('manage', $account);

        $account->update(['archived_at' => now()]);
    }

    public function delete(int $accountId): void
    {
        $account = LedgerAccount::query()->findOrFail($accountId);
        $this->authorize('manage', $account);

        if ($account->hasLines() || $account->children()->exists() || $account->system_key !== null) {
            $this->addError('account', __('ledger.errors.account_has_lines'));

            return;
        }

        if (in_array($account->id, $this->linkedAccountIds, true)) {
            $this->addError('account', __('ledger.errors.account_in_use'));

            return;
        }

        $account->delete();
    }

    /**
     * @return Collection<int, LedgerAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return LedgerAccount::query()->orderBy('code')->get();
    }

    /**
     * @return list<array{account: LedgerAccount, depth: int, ancestors: list<int>, has_children: bool, balance_minor: int}>
     */
    #[Computed]
    public function tree(): array
    {
        return AccountTree::rows($this->accounts, app(LedgerPoster::class)->trialBalance($this->workspace, CarbonImmutable::today()));
    }

    #[Computed]
    public function missingExtendedAccounts(): int
    {
        return ExtendedChart::missing($this->workspace);
    }

    #[Computed]
    public function unlinkedExtendedAccounts(): int
    {
        return ExtendedCategories::missing($this->workspace);
    }

    /**
     * Ledger accounts that back a category or a money account: those are removed from their own screens.
     *
     * @return list<int>
     */
    #[Computed]
    public function linkedAccountIds(): array
    {
        return Category::query()->where('workspace_id', $this->workspace->id)->pluck('ledger_account_id')
            ->merge(MoneyAccount::query()->where('workspace_id', $this->workspace->id)->pluck('ledger_account_id'))
            ->all();
    }

    public function render(): View
    {
        return view('livewire.ledger.chart-of-accounts')->title(__('nav.chart_of_accounts'));
    }
}
