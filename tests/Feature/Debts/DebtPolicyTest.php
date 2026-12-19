<?php

use App\Livewire\Debts\Form;
use App\Livewire\Debts\Index;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use Livewire\Livewire;

dataset('debt roles', [
    'family manager' => ['family', null, true, true, true],
    'family member' => ['family', 'family_member', true, true, false],
    'family read-only' => ['family', 'read_only', true, false, false],
    'business manager' => ['business', 'business_manager', true, true, true],
    'accountant' => ['business', 'accountant', true, true, true],
    'sales staff' => ['business', 'sales_staff', true, true, false],
    'purchasing staff' => ['business', 'purchasing_staff', true, true, false],
    'inventory officer' => ['business', 'inventory_officer', false, false, false],
]);

it('gives each role the debts access of the matrix', function (string $type, ?string $role, bool $canView, bool $canAdd, bool $canManageOthers) {
    $workspace = Workspace::factory()->{$type}()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $ownersDebt = lend($workspace, Party::factory()->for($workspace)->create(), '100', $nbe);
    $user = $role ? Membership::factory()->inWorkspace($workspace)->role($role)->create()->user : $workspace->owner;
    enterAs($workspace, $user);

    $index = Livewire::actingAs($user)->test(Index::class, ['workspace' => $workspace]);
    $canView ? $index->assertOk() : $index->assertForbidden();

    $form = Livewire::actingAs($user)->test(Form::class, ['workspace' => $workspace])->call('open');
    $canAdd ? $form->assertOk() : $form->assertForbidden();

    expect($user->can('pay', $ownersDebt))->toBe($canManageOthers)
        ->and($user->can('delete', $ownersDebt))->toBe($canManageOthers);
})->with('debt roles');

it('lets a family member manage only the debts they recorded', function () {
    $workspace = Workspace::factory()->family()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('family_member')->create()->user;
    enterAs($workspace, $member);

    $own = lend($workspace, Party::factory()->for($workspace)->create(), '100', $nbe);
    $own->forceFill(['created_by' => $member->id])->save();

    expect($member->can('pay', $own))->toBeTrue()
        ->and($member->can('writeOff', $own))->toBeTrue()
        ->and($member->can('delete', $own))->toBeTrue();
});

it('returns 404 for another workspace\'s debt', function () {
    $workspace = Workspace::factory()->personal()->create();
    $other = Workspace::factory()->personal()->create();
    $theirs = lend($other, Party::factory()->for($other)->create(), '100');

    $this->actingAs($workspace->owner)->get(route('debts.show', [$workspace, $theirs]))->assertNotFound();
    $this->actingAs($workspace->owner)->get(route('debts.show', [$other, $theirs]))->assertNotFound();
});
