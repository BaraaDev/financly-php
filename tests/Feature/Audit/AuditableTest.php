<?php

use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\WorkspaceType;
use App\Models\AuditRecord;
use App\Models\User;

it('records who created, renamed and archived a workspace with before and after values', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $workspace = app(CreateWorkspace::class)->handle($user, WorkspaceType::Family, 'Ali family', 'EGP');

    $created = AuditRecord::query()->where('auditable_type', $workspace->getMorphClass())->where('event', 'created')->sole();
    expect($created->user_id)->toBe($user->id)
        ->and($created->workspace_id)->toBe($workspace->id)
        ->and($created->new_values['name'])->toBe('Ali family');

    $workspace->update(['name' => 'Ali home']);

    $renamed = AuditRecord::query()->where('auditable_id', $workspace->id)->where('event', 'updated')->latest('id')->first();
    expect($renamed->old_values)->toBe(['name' => 'Ali family'])
        ->and($renamed->new_values)->toBe(['name' => 'Ali home']);

    $workspace->update(['archived_at' => now()]);

    $archived = AuditRecord::query()->where('auditable_id', $workspace->id)->where('event', 'updated')->latest('id')->first();
    expect($archived->old_values)->toBe(['archived_at' => null])
        ->and($archived->new_values)->toHaveKey('archived_at');
});

it('never stores hidden attributes such as invitation tokens', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $workspace = app(CreateWorkspace::class)->handle($user, WorkspaceType::Family, 'Ali family', 'EGP');
    $membership = $workspace->memberships()->first();
    $membership->update(['invitation_token_hash' => str_repeat('a', 64)]);

    $records = AuditRecord::query()->where('auditable_type', $membership->getMorphClass())->get();

    expect($records->pluck('new_values')->flatten(1)->keys()->contains('invitation_token_hash'))->toBeFalse()
        ->and(json_encode($records))->not->toContain(str_repeat('a', 64));
});
