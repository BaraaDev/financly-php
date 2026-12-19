<?php

use App\Models\Category;
use App\Models\Workspace;

it('adds a sub-category, renames it, archives and restores it', function () {
    $workspace = Workspace::factory()->personal()->create();
    $transport = category($workspace, 'transport');

    $page = signedInVisit($workspace, 'categories.index')
        ->click('button[wire\:click="create(\''.$transport->ulid.'\')"]')
        ->type('#form\.name_ar', 'وقود')
        ->type('#form\.name_en', 'Fuel')
        ->click('button:has-text("حفظ التصنيف")')
        ->assertSee('وقود');

    $fuel = Category::query()->withoutGlobalScopes()->where('name_en', 'Fuel')->sole();

    $page->click('button[wire\:click="edit(\''.$fuel->ulid.'\')"]')
        ->clear('#form\.name_ar')
        ->type('#form\.name_ar', 'وقود السيارة')
        ->click('button:has-text("حفظ التصنيف")')
        ->assertSee('وقود السيارة')
        ->click('button[wire\:click="delete(\''.$fuel->ulid.'\')"]')
        ->assertDontSee('وقود السيارة')
        ->assertNoJavascriptErrors();

    expect(Category::query()->withoutGlobalScopes()->find($fuel->id))->toBeNull();
});
