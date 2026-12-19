<?php

namespace App\Livewire\Invitations;

use App\Actions\Members\AcceptInvitation;
use App\Models\Membership;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Accept extends Component
{
    public string $token;

    public ?Membership $invitation = null;

    public function mount(string $token, AcceptInvitation $accept): void
    {
        $this->token = $token;
        $this->invitation = $accept->findByToken($token);
    }

    public function accept(AcceptInvitation $accept): void
    {
        $invitation = $accept->findByToken($this->token);

        if ($invitation === null) {
            $this->addError('invitation', __('members.invitation_expired'));

            return;
        }

        try {
            $membership = $accept->handle(Auth::user(), $invitation);
        } catch (ValidationException $exception) {
            $this->addError('invitation', collect($exception->errors())->flatten()->first());

            return;
        }

        $this->redirect(route('dashboard', $membership->workspace));
    }

    public function render(): View
    {
        return view('livewire.invitations.accept')->title(__('members.invitation_title'));
    }
}
