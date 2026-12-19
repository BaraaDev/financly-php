<?php

namespace App\Livewire\Currencies;

use App\Enums\RateSource;
use App\Models\Currency;
use App\Models\ExchangeRate;
use App\Models\ExchangeRateFetch;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Dated exchange rates of the workspace (FR-021). Correcting a rate never changes posted entries (FR-022).
 */
class Rates extends Component
{
    use WithPagination;

    public Workspace $workspace;

    public string $from_currency = 'USD';

    public string $to_currency = '';

    public string $rate = '';

    public string $effective_on = '';

    public function mount(): void
    {
        $this->authorize('viewAny', ExchangeRate::class);
        $this->to_currency = $this->workspace->base_currency;
        $this->effective_on = Clock::today()->toDateString();
    }

    public function save(): void
    {
        $existing = ExchangeRate::query()
            ->where('from_currency', $this->from_currency)
            ->where('to_currency', $this->to_currency)
            ->whereDate('effective_on', $this->effective_on)
            ->first();

        $this->authorize($existing ? 'update' : 'create', ExchangeRate::class);

        $validated = $this->validate([
            'from_currency' => ['required', 'size:3', Rule::exists('currencies', 'code')],
            'to_currency' => ['required', 'size:3', 'different:from_currency', Rule::exists('currencies', 'code')],
            'rate' => ['required', 'regex:/^\d{1,10}(\.\d{1,10})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'effective_on' => ['required', 'date'],
        ]);

        if ($existing !== null) {
            $existing->update(['rate' => $validated['rate'], 'source' => RateSource::Manual, 'created_by' => Auth::id()]);
        } else {
            ExchangeRate::create([
                'workspace_id' => $this->workspace->id,
                'from_currency' => $validated['from_currency'],
                'to_currency' => $validated['to_currency'],
                'effective_on' => $validated['effective_on'],
                'rate' => $validated['rate'],
                'source' => RateSource::Manual,
                'created_by' => Auth::id(),
            ]);
        }

        $this->reset('rate');
        $this->dispatch('toast', message: __('currencies.saved'));
    }

    /**
     * @return Collection<int, Currency>
     */
    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()->orderBy('code')->get();
    }

    /**
     * @return LengthAwarePaginator<int, ExchangeRate>
     */
    #[Computed]
    public function rates(): LengthAwarePaginator
    {
        return ExchangeRate::query()->with('creator')->latest('effective_on')->latest('id')->paginate(20);
    }

    #[Computed]
    public function lastSync(): ?ExchangeRateFetch
    {
        return ExchangeRateFetch::latestSuccessful();
    }

    public function render(): View
    {
        return view('livewire.currencies.rates')->title(__('nav.exchange_rates'));
    }
}
