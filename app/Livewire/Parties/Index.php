<?php

namespace App\Livewire\Parties;

use App\Actions\Parties\ArchiveParty;
use App\Actions\Parties\CreateParty;
use App\Actions\Parties\FindPossibleDuplicates;
use App\Enums\PartyRole;
use App\Livewire\Forms\PartyForm;
use App\Models\Party;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The people and organizations register (US5).
 */
class Index extends Component
{
    use WithPagination;

    public Workspace $workspace;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $role = '';

    #[Url]
    public bool $showArchived = false;

    public PartyForm $form;

    public ?int $editingId = null;

    /** @var list<string> */
    public array $duplicates = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Party::class);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'role', 'showArchived'], true)) {
            $this->resetPage();
        }
    }

    public function create(): void
    {
        $this->authorize('create', Party::class);

        $this->form->reset();
        $this->editingId = null;
        $this->duplicates = [];
        $this->dispatch('open-dialog', 'party');
    }

    public function edit(int $partyId): void
    {
        $party = Party::query()->findOrFail($partyId);
        $this->authorize('update', $party);

        $this->form->fillFrom($party);
        $this->editingId = $party->id;
        $this->duplicates = [];
        $this->dispatch('open-dialog', 'party');
    }

    public function save(bool $confirmDuplicate = false, ?CreateParty $createParty = null, ?FindPossibleDuplicates $findDuplicates = null): void
    {
        $createParty ??= app(CreateParty::class);
        $findDuplicates ??= app(FindPossibleDuplicates::class);

        $party = $this->editingId ? Party::query()->findOrFail($this->editingId) : null;
        $this->authorize($party ? 'update' : 'create', $party ?? Party::class);

        $this->form->validate();

        if (! $confirmDuplicate) {
            $this->duplicates = $findDuplicates
                ->handle($this->workspace, $this->form->name, $this->form->phone, $this->editingId)
                ->pluck('name')
                ->all();

            if ($this->duplicates !== []) {
                return;
            }
        }

        if ($party !== null) {
            $party->update($this->form->payload());
        } else {
            $createParty->handle($this->workspace, $this->form->payload());
        }

        $this->form->reset();
        $this->editingId = null;
        $this->duplicates = [];
        $this->dispatch('close-dialog');
        $this->dispatch('toast', message: __('parties.saved'));
    }

    public function archive(int $partyId, ArchiveParty $archiveParty): void
    {
        $party = Party::query()->findOrFail($partyId);
        $this->authorize('archive', $party);

        $archiveParty->handle($party);
        $this->dispatch('toast', message: __('parties.archived'));
    }

    public function restore(int $partyId, ArchiveParty $archiveParty): void
    {
        $party = Party::query()->findOrFail($partyId);
        $this->authorize('archive', $party);

        $archiveParty->restore($party);
    }

    /**
     * @return LengthAwarePaginator<int, Party>
     */
    #[Computed]
    public function parties(): LengthAwarePaginator
    {
        $role = PartyRole::tryFrom($this->role);

        return Party::query()
            ->when($this->showArchived, fn ($query) => $query->archived(), fn ($query) => $query->active())
            ->when($role, fn ($query) => $query->withRole($role))
            ->search($this->search)
            ->orderBy('name')
            ->paginate(25);
    }

    public function render(): View
    {
        return view('livewire.parties.index', [
            'partyRoles' => PartyRole::cases(),
        ])->title(__('nav.parties'));
    }
}
