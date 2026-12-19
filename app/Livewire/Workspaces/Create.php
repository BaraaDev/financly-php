<?php

namespace App\Livewire\Workspaces;

use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceType;
use App\Models\Currency;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Onboarding steps 1–2 (artboard 34): choose the space type, then name it and pick its base currency.
 */
class Create extends Component
{
    public string $type = 'family';

    public string $name = '';

    public string $base_currency = 'EGP';

    public bool $welcome = false;

    public function mount(): void
    {
        $this->authorize('create', Workspace::class);
        $this->welcome = request()->routeIs('onboarding');
        $this->type = $this->hasPersonalWorkspace() ? 'family' : 'personal';
    }

    public function save(CreateWorkspace $createWorkspace): void
    {
        $this->authorize('create', Workspace::class);

        $validated = $this->validate([
            'type' => ['required', Rule::enum(WorkspaceType::class)],
            'name' => ['required', 'string', 'max:120'],
            'base_currency' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')],
        ]);

        if ($validated['type'] === WorkspaceType::Personal->value && $this->hasPersonalWorkspace()) {
            $this->addError('type', __('workspaces.personal_exists'));

            return;
        }

        $workspace = $createWorkspace->handle(
            Auth::user(),
            WorkspaceType::from($validated['type']),
            $validated['name'],
            $validated['base_currency'],
        );

        $this->redirect($this->welcome ? route('onboarding.first-account', $workspace) : route('dashboard', $workspace), navigate: true);
    }

    /**
     * @return Collection<int, Currency>
     */
    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()->orderByRaw("code = 'EGP' desc")->orderBy('code')->get();
    }

    public function hasPersonalWorkspace(): bool
    {
        return Workspace::query()
            ->where('owner_id', Auth::id())
            ->where('type', WorkspaceType::Personal)
            ->exists();
    }

    public function render(): View
    {
        return view('livewire.workspaces.create')->title(__('workspaces.create_title'));
    }
}
