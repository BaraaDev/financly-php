<?php

use App\Actions\Categories\ArchiveCategory;
use App\Actions\Categories\CreateCategory;
use App\Actions\Categories\DeleteCategory;
use App\Actions\Categories\RenameCategory;
use App\Enums\TransactionKind;
use App\Exceptions\HasHistory;
use App\Livewire\Categories\Index;
use App\Livewire\Transactions\Form;
use App\Models\Category;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\DashboardFigures;
use App\Support\Finance\TransactionFilters;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    enterAs($this->workspace, $this->workspace->owner);
    $this->transport = category($this->workspace, 'transport');
});

it('adds a sub-category with its own ledger sub-account and rolls it up into the main one', function () {
    $fuel = app(CreateCategory::class)->handle($this->workspace, ['kind' => 'expense', 'parent' => $this->transport->ulid, 'name_ar' => 'وقود', 'name_en' => 'Fuel', 'icon' => 'fuel']);
    $cib = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('1000')->create();
    record($cib, TransactionKind::Expense, '300', $fuel, '2026-10-12');
    record($cib, TransactionKind::Expense, '200', $this->transport, '2026-10-13');

    expect($fuel->ledgerAccount)->code->toBe('5400-01')->parent_id->toBe($this->transport->ledger_account_id)
        ->and(DashboardFigures::topCategories($this->workspace, CarbonImmutable::parse('2026-10-01'))[0])
        ->category->id->toBe($this->transport->id)
        ->and((string) DashboardFigures::topCategories($this->workspace, CarbonImmutable::parse('2026-10-01'))[0]['value']->getAmount())->toBe('500.00')
        ->and(TransactionFilters::fromArray(['category' => $this->transport->ulid])->query()->count())->toBe(2);
});

it('renames the category and its ledger account in both languages', function () {
    app(RenameCategory::class)->handle($this->transport, ['name_ar' => 'التنقل', 'name_en' => 'Getting around', 'cost_behavior' => 'fixed']);

    expect($this->transport->refresh())->name_ar->toBe('التنقل')->cost_behavior->value->toBe('fixed')
        ->and($this->transport->ledgerAccount->name_en)->toBe('Getting around');
});

it('keeps archived categories on past entries but stops offering them', function () {
    $fuel = Category::factory()->subOf($this->transport)->create(['name_ar' => 'وقود']);
    $cib = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $petrol = record($cib, TransactionKind::Expense, '300', $fuel, '2026-10-12');

    app(ArchiveCategory::class)->handle($this->transport);

    expect($fuel->refresh()->isArchived())->toBeTrue()
        ->and($this->transport->refresh()->isArchived())->toBeTrue()
        ->and($petrol->refresh()->category->name_ar)->toBe('وقود');

    Livewire::actingAs($this->workspace->owner)->test(Form::class, ['workspace' => $this->workspace])
        ->call('open')
        ->assertDontSee('وقود');
});

it('deletes only unused categories and offers archiving otherwise', function () {
    $unused = Category::factory()->subOf($this->transport)->create();
    $used = Category::factory()->subOf($this->transport)->create();
    record(MoneyAccount::factory()->for($this->workspace)->bank()->create(), TransactionKind::Expense, '10', $used);

    app(DeleteCategory::class)->handle($unused);

    expect(Category::query()->find($unused->id))->toBeNull()
        ->and(fn () => app(DeleteCategory::class)->handle($used))->toThrow(HasHistory::class)
        ->and(fn () => app(DeleteCategory::class)->handle($this->transport))->toThrow(HasHistory::class);
});

it('lets only members who may edit transactions manage categories', function () {
    $family = Workspace::factory()->family()->create();
    $member = Membership::factory()->inWorkspace($family)->role('family_member')->create()->user;
    enterAs($family, $member);

    Livewire::actingAs($member)->test(Index::class, ['workspace' => $family])
        ->assertOk()
        ->call('create')
        ->assertForbidden();
});
