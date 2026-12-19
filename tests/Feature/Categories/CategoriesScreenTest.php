<?php

use App\Livewire\Categories\Index;
use App\Models\Category;
use App\Models\Membership;
use App\Models\Workspace;
use Livewire\Livewire;

it('lists main categories with their sub-categories and the fixed or variable pill', function () {
    $workspace = Workspace::factory()->personal()->create();
    Category::factory()->subOf(category($workspace, 'transport'))->create(['name_ar' => 'وقود']);
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->assertSeeInOrder(['السكن والفواتير', 'ثابت', 'المواصلات', 'وقود'])
        ->set('kind', 'income')
        ->assertSee('الراتب')
        ->assertDontSee('وقود');
});

it('adds, renames, archives and restores categories through dialogs', function () {
    $workspace = Workspace::factory()->personal()->create();
    $transport = category($workspace, 'transport');
    enterAs($workspace, $workspace->owner);

    $page = Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->call('create', $transport->ulid)
        ->set('form.name_ar', 'وقود')
        ->set('form.name_en', 'Fuel')
        ->set('form.icon', 'fuel')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('وقود');

    $fuel = Category::query()->where('name_en', 'Fuel')->sole();
    expect($fuel->parent_id)->toBe($transport->id);

    $page->call('create', $fuel->ulid)
        ->set('form.name_ar', 'بنزين')
        ->set('form.name_en', 'Petrol')
        ->call('save')
        ->assertHasErrors('form.parent');

    $page->call('create', $transport->ulid)
        ->set('form.name_ar', 'وقود')
        ->set('form.name_en', 'Fuel 2')
        ->call('save')
        ->assertHasErrors('form.name_ar');

    $page->call('edit', $fuel->ulid)
        ->set('form.name_ar', 'وقود السيارة')
        ->call('save')
        ->assertSee('وقود السيارة')
        ->call('confirmArchive', $fuel->ulid)
        ->call('archive')
        ->assertDontSee('وقود السيارة')
        ->set('archived', true)
        ->assertSee('وقود السيارة')
        ->call('restore', $fuel->ulid);

    expect($fuel->refresh()->isArchived())->toBeFalse();
});

it('shows no actions to read-only members', function () {
    $workspace = Workspace::factory()->family()->create();
    $viewer = Membership::factory()->inWorkspace($workspace)->role('read_only')->create()->user;
    enterAs($workspace, $viewer);

    Livewire::actingAs($viewer)->test(Index::class, ['workspace' => $workspace])
        ->assertSee('المواصلات')
        ->assertDontSee('إضافة تصنيف')
        ->assertDontSee('تعديل التصنيف');
});
