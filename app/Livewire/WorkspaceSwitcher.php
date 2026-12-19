<?php

namespace App\Livewire;

use App\Enums\MembershipStatus;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * The workspace menu at the top of the sidebar (FR-010).
 */
class WorkspaceSwitcher extends Component
{
    public Workspace $workspace;

    public bool $showArchived = false;

    /**
     * @return Collection<int, Workspace>
     */
    #[Computed]
    public function workspaces(): Collection
    {
        return self::workspacesOf((int) Auth::id(), $this->showArchived);
    }

    /**
     * Read once per request: the layout renders the switcher twice, in the desktop sidebar and in the phone drawer.
     *
     * @return Collection<int, Workspace>
     */
    private static function workspacesOf(int $userId, bool $showArchived): Collection
    {
        return once(fn (): Collection => Workspace::query()
            ->whereHas('memberships', fn ($query) => $query
                ->where('user_id', $userId)
                ->where('status', MembershipStatus::Active))
            ->when(! $showArchived, fn ($query) => $query->whereNull('archived_at'))
            ->orderByRaw("type = 'personal' desc")
            ->orderBy('name')
            ->get());
    }

    public function render(): View
    {
        return view('livewire.workspace-switcher');
    }
}
