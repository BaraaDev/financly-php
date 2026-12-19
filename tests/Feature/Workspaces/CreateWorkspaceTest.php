<?php

use App\Actions\Workspaces\ArchiveWorkspace;
use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceType;
use App\Livewire\Workspaces\Create;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('creates a business workspace owned by the user with its default roles', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    Livewire::test(Create::class)
        ->set('type', 'business')
        ->set('name', 'Al Nour Store')
        ->set('base_currency', 'EGP')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    $workspace = Workspace::query()->where('name', 'Al Nour Store')->sole();

    expect($workspace->type)->toBe(WorkspaceType::Business)
        ->and($workspace->isOwnedBy($user))->toBeTrue()
        ->and($workspace->color())->toBe('#2457C5')
        ->and($user->activeMembershipIn($workspace)->role)->toBe('business_owner')
        ->and(Role::query()->where('workspace_id', $workspace->id)->pluck('name')->all())
        ->toContain('business_owner', 'accountant', 'sales_staff', 'read_only');
});

it('creates a workspace without loading the roles of other workspaces', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $other = Workspace::factory()->business()->create();

    $loadedFrom = [];
    Role::retrieved(function (Role $role) use (&$loadedFrom): void {
        $loadedFrom[] = $role->workspace_id;
    });

    app(CreateWorkspace::class)->handle($user, WorkspaceType::Business, 'Al Nour Store', 'EGP');

    expect($loadedFrom)->not->toContain($other->id);
});

it('creates a family workspace', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    Livewire::test(Create::class)
        ->set('type', 'family')
        ->set('name', 'عائلة علي')
        ->set('base_currency', 'USD')
        ->call('save')
        ->assertHasNoErrors();

    $workspace = Workspace::query()->where('name', 'عائلة علي')->sole();

    expect($workspace->type)->toBe(WorkspaceType::Family)
        ->and($workspace->base_currency)->toBe('USD')
        ->and($workspace->color())->toBe('#6345B8');
});

it('does not create a second personal workspace', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    Livewire::test(Create::class)
        ->set('type', 'personal')
        ->set('name', 'Second personal')
        ->set('base_currency', 'EGP')
        ->call('save')
        ->assertHasErrors('type');

    expect(Workspace::query()->where('owner_id', $user->id)->count())->toBe(1);
});

it('validates the name and currency', function () {
    $this->actingAs(User::factory()->withPersonalWorkspace()->create());

    Livewire::test(Create::class)
        ->set('type', 'family')
        ->set('name', '')
        ->set('base_currency', 'XXX')
        ->call('save')
        ->assertHasErrors(['name', 'base_currency']);
});

it('accepts members only outside personal workspaces', function () {
    expect(WorkspaceType::Personal->acceptsMembers())->toBeFalse()
        ->and(WorkspaceType::Family->acceptsMembers())->toBeTrue()
        ->and(WorkspaceType::Business->acceptsMembers())->toBeTrue();
});

it('lets the owner rename and archive a workspace', function () {
    $workspace = Workspace::factory()->family()->create(['name' => 'Old name']);

    $this->actingAs($workspace->owner);
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));

    expect($workspace->owner->can('update', $workspace))->toBeTrue()
        ->and($workspace->owner->can('archive', $workspace))->toBeTrue();

    app(ArchiveWorkspace::class)->handle($workspace);

    expect($workspace->refresh()->isArchived())->toBeTrue();
});
