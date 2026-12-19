<?php

namespace App\Livewire\Ledger;

use App\Enums\PeriodStatus;
use App\Models\FinancialPeriod;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Monthly financial periods; closed months refuse new and reversed entries (FR-033).
 */
class Periods extends Component
{
    public Workspace $workspace;

    public function mount(): void
    {
        $this->authorize('viewAny', FinancialPeriod::class);
    }

    public function close(int $periodId): void
    {
        $this->change($periodId, PeriodStatus::Closed);
        $this->dispatch('toast', message: __('ledger_ui.period_closed'));
    }

    public function reopen(int $periodId): void
    {
        $this->change($periodId, PeriodStatus::Open);
        $this->dispatch('toast', message: __('ledger_ui.period_reopened'));
    }

    /**
     * @return Collection<int, FinancialPeriod>
     */
    #[Computed]
    public function periods(): Collection
    {
        return FinancialPeriod::query()->with('closer')->latest('starts_on')->get();
    }

    public function render(): View
    {
        return view('livewire.ledger.periods')->title(__('nav.periods'));
    }

    private function change(int $periodId, PeriodStatus $status): void
    {
        $period = FinancialPeriod::query()->findOrFail($periodId);
        $this->authorize('change', $period);

        DB::transaction(function () use ($period, $status): void {
            $locked = FinancialPeriod::query()->lockForUpdate()->findOrFail($period->id);

            $locked->update([
                'status' => $status,
                'closed_by' => $status === PeriodStatus::Closed ? Auth::id() : null,
                'closed_at' => $status === PeriodStatus::Closed ? now() : null,
            ]);
        });

        unset($this->periods);
    }
}
