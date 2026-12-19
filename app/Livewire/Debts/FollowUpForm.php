<?php

namespace App\Livewire\Debts;

use App\Actions\Debts\LogFollowUp;
use App\Enums\FollowUpChannel;
use App\Http\Requests\Debts\StoreFollowUpRequest;
use App\Models\Debt;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Log a call, message or visit about a debt and when to follow up next (US6).
 */
class FollowUpForm extends Component
{
    public Workspace $workspace;

    public Debt $debt;

    public string $channel = 'call';

    public string $note = '';

    public string $next_follow_up_on = '';

    #[On('open-debt-follow-up')]
    public function open(): void
    {
        $this->authorize('pay', $this->debt);
        $this->resetErrorBag();
        $this->reset('channel', 'note', 'next_follow_up_on');

        $this->dispatch('open-dialog', 'debt-follow-up');
    }

    public function save(LogFollowUp $logFollowUp): void
    {
        $this->authorize('pay', $this->debt);
        $this->validate(StoreFollowUpRequest::rulesFor());

        $logFollowUp->handle(
            $this->debt,
            FollowUpChannel::from($this->channel),
            $this->note ?: null,
            $this->next_follow_up_on !== '' ? CarbonImmutable::parse($this->next_follow_up_on) : null,
            Auth::user(),
        );

        $this->dispatch('close-dialog');
        $this->dispatch('debt-saved', debt: $this->debt->ulid);
        $this->dispatch('toast', message: __('debts.follow_up.saved'));
    }

    public function render(): View
    {
        return view('livewire.debts.follow-up-form', [
            'channels' => array_filter(FollowUpChannel::cases(), fn (FollowUpChannel $channel): bool => $channel !== FollowUpChannel::Reminder),
        ]);
    }
}
