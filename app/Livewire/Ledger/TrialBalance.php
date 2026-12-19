<?php

namespace App\Livewire\Ledger;

use App\Ledger\LedgerPoster;
use App\Ledger\TrialBalance as TrialBalanceReport;
use App\Models\JournalEntry;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Trial balance for any date (FR-034).
 */
class TrialBalance extends Component
{
    public Workspace $workspace;

    #[Url(as: 'as_of')]
    public string $asOf = '';

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->asOf = $this->asOf !== '' ? $this->asOf : now()->toDateString();
    }

    #[Computed]
    public function report(): TrialBalanceReport
    {
        return app(LedgerPoster::class)->trialBalance($this->workspace, CarbonImmutable::parse($this->asOf));
    }

    public function render(): View
    {
        return view('livewire.ledger.trial-balance')->title(__('nav.trial_balance'));
    }
}
