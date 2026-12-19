<?php

namespace App\Mail;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkspaceInvitation extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Membership $membership,
        public string $token,
        public User $inviter,
    ) {
        $this->locale($inviter->locale ?? config('app.locale'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('members.invitation_subject', ['workspace' => $this->membership->workspace->name]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.workspace-invitation',
            with: [
                'workspaceName' => $this->membership->workspace->name,
                'inviterName' => $this->inviter->name,
                'roleLabel' => __('enums.role.'.$this->membership->role),
                'url' => route('invitations.accept', $this->token),
                'expiresAt' => $this->membership->invitation_expires_at,
            ],
        );
    }
}
