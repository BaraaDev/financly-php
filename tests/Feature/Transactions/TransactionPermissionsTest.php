<?php

use App\Enums\TransactionKind;
use App\Livewire\Transactions\Form;
use App\Livewire\Transactions\Show;
use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Livewire\Livewire;

dataset('transaction roles', [
    'family manager' => ['family', null, true, true],
    'family member' => ['family', 'family_member', true, false],
    'family read-only' => ['family', 'read_only', false, false],
    'accountant' => ['business', 'accountant', true, true],
    'sales staff' => ['business', 'sales_staff', false, false],
]);

it('lets each role record and correct others\' entries only as allowed', function (string $type, ?string $role, bool $canAdd, bool $canEditOthers) {
    $workspace = Workspace::factory()->{$type}()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $ownersEntry = record($nbe, TransactionKind::Expense, '100', category($workspace, $type === 'business' ? 'operating_expenses' : 'groceries'));
    $user = $role ? Membership::factory()->inWorkspace($workspace)->role($role)->create()->user : $workspace->owner;
    enterAs($workspace, $user);

    $add = Livewire::actingAs($user)->test(Form::class, ['workspace' => $workspace])->call('open');
    $canAdd ? $add->assertOk() : $add->assertForbidden();

    $edit = Livewire::actingAs($user)->test(Form::class, ['workspace' => $workspace])->call('open', 'expense', $ownersEntry->ulid);
    $canEditOthers || $role === null ? $edit->assertOk() : $edit->assertForbidden();

    $this->actingAs($user)->get(route('transactions.show', [$workspace, $ownersEntry]))->assertOk();
})->with('transaction roles');

it('lets a family member correct and delete only the entries they created', function () {
    $workspace = Workspace::factory()->family()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('family_member')->create()->user;
    $managersEntry = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'));
    $ownEntry = record($nbe, TransactionKind::Expense, '50', category($workspace, 'groceries'), actor: $member);
    enterAs($workspace, $member);

    expect($member->can('update', $ownEntry))->toBeTrue()
        ->and($member->can('delete', $ownEntry))->toBeTrue()
        ->and($member->can('update', $managersEntry))->toBeFalse()
        ->and($member->can('delete', $managersEntry))->toBeFalse();

    Livewire::actingAs($member)->test(Show::class, ['workspace' => $workspace, 'transaction' => $managersEntry])
        ->assertDontSee('تعديل المعاملة')
        ->call('confirmDelete')
        ->assertForbidden();

    $membership = $member->activeMembershipIn($workspace);
    MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => 'transactions.add']);
    enterAs($workspace, $member);

    expect($member->can('update', $ownEntry))->toBeFalse();
});

it('returns 404 for a transaction of another workspace', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $expense = record($nbe, TransactionKind::Expense, '100', category($workspace, 'groceries'));
    $outsider = Workspace::factory()->personal()->create();

    $this->actingAs($outsider->owner)->get(route('transactions.show', [$outsider, $expense]))->assertNotFound();
});
