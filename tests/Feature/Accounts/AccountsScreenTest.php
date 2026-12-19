<?php

use App\Livewire\Accounts\Form;
use App\Livewire\Accounts\Index;
use App\Models\ExchangeRate;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('groups accounts by kind with the available total and the dollar account at today\'s rate', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('47.67', '2026-10-30')->create();
    MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('96420')->create(['name' => 'البنك الأهلي · جاري']);
    MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->withOpeningBalance('1200')->openedOn('2026-10-30')->create(['name' => 'حساب دولاري']);
    MoneyAccount::factory()->for($workspace)->ewallet()->withOpeningBalance('3180')->create(['name' => 'محفظة إلكترونية']);
    MoneyAccount::factory()->for($workspace)->card()->create(['name' => 'بطاقة ائتمان · الأهلي', 'credit_limit_minor' => 3_000_000, 'payment_day' => 25]);
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->assertOk()
        ->assertSeeInOrder(['المتاح في كل الحسابات', '156,804', 'البنوك', 'البنك الأهلي · جاري', 'حساب دولاري', 'محافظ ونقدية', 'محفظة إلكترونية', 'بطاقات', 'بطاقة ائتمان · الأهلي'])
        ->assertSee('بسعر اليوم 47.67')
        ->assertSee('57,204')
        ->assertSee('الحد 30,000 · السداد يوم 25')
        ->assertSee('مسددة');
});

it('opens the detail panel with weekly bars and the last movements', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('96420')->create(['name' => 'البنك الأهلي · جاري']);
    enterAs($workspace, $workspace->owner);

    Livewire::withQueryParams(['account' => $nbe->ulid])
        ->actingAs($workspace->owner)
        ->test(Index::class, ['workspace' => $workspace])
        ->assertSee('الرصيد الحالي')
        ->assertSee('96,420.00')
        ->assertSee('الرصيد في نهاية كل أسبوع خلال آخر 6 أسابيع')
        ->assertSee('الحساب الذي له حركات لا يُحذف، بل يُؤرشف ويبقى تاريخه.')
        ->assertSee('تعديل الحساب');
});

it('adds and edits an account through the dialog form, with validation', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open')
        ->set('form.kind', 'bank')
        ->set('form.name', '')
        ->set('form.opening_balance', '12.345')
        ->call('save')
        ->assertHasErrors(['form.name', 'form.opening_balance'])
        ->set('form.name', 'CIB · ادخار')
        ->set('form.opening_balance', '58000')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('account-saved');

    $account = MoneyAccount::query()->sole();
    expect($account->name)->toBe('CIB · ادخار')->and($account->opening_balance_minor)->toBe(5_800_000);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open', $account->ulid)
        ->assertSet('form.name', 'CIB · ادخار')
        ->set('form.name', 'CIB · Savings')
        ->set('form.low_balance', '5000')
        ->call('save')
        ->assertHasNoErrors();

    expect($account->refresh()->name)->toBe('CIB · Savings')
        ->and($account->low_balance_minor)->toBe(500_000)
        ->and($account->ledgerAccount->name_en)->toBe('CIB · Savings');
});

it('archives after confirmation and lists archived accounts separately', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('500')->create(['name' => 'NBE']);
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->call('confirmArchive', $nbe->ulid)
        ->assertSee('أرشفة «NBE»؟')
        ->call('archive')
        ->assertDontSee('NBE')
        ->set('archived', true)
        ->assertSee('NBE');

    expect($nbe->refresh()->isArchived())->toBeTrue();
});

it('shows the empty state when there are no accounts', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])->assertSee('أضف أول حساب');
});

it('hides add, edit and archive from read-only members', function () {
    $workspace = Workspace::factory()->family()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create(['name' => 'NBE']);
    $viewer = Membership::factory()->inWorkspace($workspace)->role('read_only')->create()->user;
    enterAs($workspace, $viewer);

    Livewire::withQueryParams(['account' => $nbe->ulid])->actingAs($viewer)->test(Index::class, ['workspace' => $workspace])
        ->assertOk()
        ->assertSee('NBE')
        ->assertDontSee('إضافة حساب')
        ->assertDontSee('تعديل الحساب')
        ->assertDontSee('أرشفة')
        ->call('confirmArchive', $nbe->ulid)
        ->assertForbidden();
});
