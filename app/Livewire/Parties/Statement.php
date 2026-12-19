<?php

namespace App\Livewire\Parties;

use App\Models\Debt;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\PartyStatement;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Everything owed between me and one party for a period, per currency, with a CSV export and a print view (US7).
 */
class Statement extends Component
{
    public Workspace $workspace;

    public Party $party;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Debt::class);
    }

    /**
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function statements(): array
    {
        return PartyStatement::for($this->workspace, $this->party, $this->date($this->from), $this->date($this->to));
    }

    private function date(string $value): ?CarbonImmutable
    {
        try {
            return $value !== '' ? CarbonImmutable::parse($value) : null;
        } catch (InvalidFormatException) {
            return null;
        }
    }

    public function render(): View
    {
        return view('livewire.parties.statement')->title(__('debts.statement.title', ['party' => $this->party->name]));
    }
}
