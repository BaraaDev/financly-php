<?php

use App\Actions\Members\AcceptInvitation;
use App\Actions\Members\InviteMember;
use App\Enums\MembershipStatus;
use App\Livewire\Invitations\Accept;
use App\Mail\WorkspaceInvitation;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => Mail::fake());

it('invites by email with a hashed, expiring token', function () {
    $workspace = Workspace::factory()->business()->create();

    [$membership, $token] = app(InviteMember::class)->handle($workspace, $workspace->owner, 'Rania@Example.com', 'accountant');

    expect($membership->status)->toBe(MembershipStatus::Invited)
        ->and($membership->invited_email)->toBe('rania@example.com')
        ->and($membership->invitation_token_hash)->toBe(hash('sha256', $token))
        ->and($membership->invitation_expires_at->diffInDays(now()->addDays(7)))->toBeLessThan(1);

    Mail::assertQueued(WorkspaceInvitation::class, fn (WorkspaceInvitation $mail) => $mail->hasTo('rania@example.com'));
});

it('lets the invited person join with the given role', function () {
    $workspace = Workspace::factory()->business()->create();
    $invitee = User::factory()->create(['email' => 'rania@example.com']);
    [, $token] = app(InviteMember::class)->handle($workspace, $workspace->owner, 'rania@example.com', 'accountant');

    $this->actingAs($invitee)
        ->get(route('invitations.accept', $token))
        ->assertOk()
        ->assertSee($workspace->name);

    Livewire::test(Accept::class, ['token' => $token])
        ->call('accept')
        ->assertRedirect(route('dashboard', $workspace));

    $membership = $invitee->activeMembershipIn($workspace);
    app(CurrentWorkspace::class)->set($workspace, $membership->load('denials'));
    $invitee->unsetRelation('roles');

    expect($membership->role)->toBe('accountant')
        ->and($membership->invitation_token_hash)->toBeNull()
        ->and($invitee->can('ledger.add'))->toBeTrue();
});

it('refuses an invitation after 7 days', function () {
    $membership = Membership::factory()->expired('rania@example.com')->create();
    $invitee = User::factory()->create(['email' => 'rania@example.com']);

    app(AcceptInvitation::class)->handle($invitee, $membership);
})->throws(ValidationException::class);

it('refuses an invitation meant for another email', function () {
    $membership = Membership::factory()->invited('rania@example.com')->create();

    app(AcceptInvitation::class)->handle(User::factory()->create(), $membership);
})->throws(ValidationException::class);

it('resends by renewing the token and expiry, and cancels', function () {
    $workspace = Workspace::factory()->business()->create();
    [$first, $firstToken] = app(InviteMember::class)->handle($workspace, $workspace->owner, 'rania@example.com', 'accountant');
    $this->travel(3)->days();

    [$second, $secondToken] = app(InviteMember::class)->handle($workspace, $workspace->owner, 'rania@example.com', 'accountant');

    expect($second->id)->toBe($first->id)
        ->and($secondToken)->not->toBe($firstToken)
        ->and($second->invitation_expires_at->isAfter(now()->addDays(6)))->toBeTrue();

    app(InviteMember::class)->cancel($second);

    expect(Membership::query()->find($second->id))->toBeNull();
});

it('does not invite someone who is already a member', function () {
    $workspace = Workspace::factory()->business()->create();

    app(InviteMember::class)->handle($workspace, $workspace->owner, $workspace->owner->email, 'accountant');
})->throws(ValidationException::class);

it('does not invite anyone into a personal workspace', function () {
    $workspace = Workspace::factory()->personal()->create();

    app(InviteMember::class)->handle($workspace, $workspace->owner, 'rania@example.com', 'read_only');
})->throws(ValidationException::class);

it('does not invite with the owner role', function () {
    $workspace = Workspace::factory()->business()->create();

    app(InviteMember::class)->handle($workspace, $workspace->owner, 'rania@example.com', 'business_owner');
})->throws(ValidationException::class);
