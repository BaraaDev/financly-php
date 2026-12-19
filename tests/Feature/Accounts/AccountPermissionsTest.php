<?php

use App\Livewire\Accounts\Form;
use App\Livewire\Accounts\Index;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

dataset('account roles', [
    'family manager' => ['family', null, true, true],
    'family member' => ['family', 'family_member', false, false],
    'family read-only' => ['family', 'read_only', false, false],
    'accountant' => ['business', 'accountant', true, true],
    'business manager' => ['business', 'business_manager', true, true],
    'sales staff' => ['business', 'sales_staff', false, false],
]);

it('lets each role add and archive accounts only as allowed', function (string $type, ?string $role, bool $canAdd, bool $canArchive) {
    $workspace = Workspace::factory()->{$type}()->create();
    $account = MoneyAccount::factory()->for($workspace)->bank()->create();
    $user = $role ? Membership::factory()->inWorkspace($workspace)->role($role)->create()->user : $workspace->owner;
    enterAs($workspace, $user);

    $form = Livewire::actingAs($user)->test(Form::class, ['workspace' => $workspace])->call('open');
    $canAdd ? $form->assertOk() : $form->assertForbidden();

    $page = Livewire::actingAs($user)->test(Index::class, ['workspace' => $workspace])->assertOk()->call('confirmArchive', $account->ulid);
    $canArchive ? $page->assertOk() : $page->assertForbidden();

    Sanctum::actingAs($user);
    $this->postJson("/api/v1/workspaces/{$workspace->ulid}/money-accounts", ['kind' => 'cash', 'name' => 'Cash', 'currency' => 'EGP'])
        ->assertStatus($canAdd ? 201 : 403);
})->with('account roles');

it('hides the accounts page from the inventory officer and other workspaces', function () {
    $workspace = Workspace::factory()->business()->create();
    $account = MoneyAccount::factory()->for($workspace)->bank()->create();
    $officer = Membership::factory()->inWorkspace($workspace)->role('inventory_officer')->create()->user;

    $this->actingAs($officer)->get(route('accounts.index', $workspace))->assertForbidden();

    $outsider = User::factory()->create();
    $this->actingAs($outsider)->get(route('accounts.index', $workspace))->assertNotFound();

    Sanctum::actingAs(Workspace::factory()->personal()->create()->owner);
    $this->patchJson("/api/v1/workspaces/{$workspace->ulid}/money-accounts/{$account->ulid}", ['name' => 'x'])->assertNotFound();
});
