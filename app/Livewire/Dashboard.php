<?php

namespace App\Livewire;

use App\Models\ApplePayPayment;
use App\Models\DebtInstallment;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\DashboardFigures;
use App\Support\Finance\DebtSummary;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Workspace home with real figures for the selected month (artboard 04, US5).
 */
class Dashboard extends Component
{
    public Workspace $workspace;

    #[Url]
    public ?string $month = null;

    public string $latestKind = '';

    public function mount(): void
    {
        $this->month ??= Clock::today()->format('Y-m');
    }

    #[On('transaction-saved')]
    #[On('account-saved')]
    #[On('debt-saved')]
    public function refresh(): void
    {
        unset($this->figures, $this->debts);
    }

    #[Computed]
    public function selectedMonth(): CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}$/', (string) $this->month) === 1
            ? CarbonImmutable::parse($this->month.'-01')
            : Clock::today()->startOfMonth();
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function figures(): array
    {
        return DashboardFigures::for($this->workspace, $this->selectedMonth);
    }

    /**
     * How many Apple Pay payments wait for their account, for members who may record them.
     */
    #[Computed]
    public function pendingApplePay(): int
    {
        return auth()->user()->can('create', Transaction::class) ? ApplePayPayment::query()->pending()->count() : 0;
    }

    /**
     * The debts card: totals both ways, the debt late the longest, and what falls due in the next 30 days (FR-015).
     *
     * @return array{summary: array<string, mixed>, most_overdue: array<string, mixed>|null, upcoming: Collection<int, DebtInstallment>}|null
     */
    #[Computed]
    public function debts(): ?array
    {
        if (! auth()->user()->can('debts.view')) {
            return null;
        }

        return [
            'summary' => DebtSummary::for($this->workspace),
            'most_overdue' => DebtSummary::mostOverdue($this->workspace),
            'upcoming' => DebtSummary::upcoming($this->workspace),
        ];
    }

    /**
     * @return list<CarbonImmutable>
     */
    #[Computed]
    public function months(): array
    {
        $start = Clock::today()->startOfMonth();

        return array_map(fn (int $offset): CarbonImmutable => $start->subMonths($offset), range(0, 11));
    }

    public function render(): View
    {
        return view('livewire.dashboard')->title($this->workspace->name);
    }
}
