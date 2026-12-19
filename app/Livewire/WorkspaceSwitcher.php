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
        return Workspace::query()
            ->whereHas('memberships', fn ($query) => $query
                ->where('user_id', Auth::id())
                ->where('status', MembershipStatus::Active))
            ->when(! $this->showArchived, fn ($query) => $query->whereNull('archived_at'))
            ->orderByRaw("type = 'personal' desc")
            ->orderBy('name')
            ->get();
    }

    public function render(): View
    {
        return view('livewire.workspace-switcher');
    }
}
