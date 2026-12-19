<?php

use App\Enums\TransactionKind;
use App\Livewire\Transactions\Index;
use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('groups the current month by day, newest first, with each day\'s net and the summary', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('50000')->create(['name' => 'البنك الأهلي']);
    $cib = MoneyAccount::factory()->for($workspace)->bank()->create(['name' => 'CIB']);
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create(['name' => 'حساب دولاري']);
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-25')->create();
    record($nbe, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    record($nbe, TransactionKind::Expense, '860', category($workspace, 'restaurants'), '2026-10-30', description: 'مطعم · غداء عمل');
    record($cib, TransactionKind::Transfer, '10000', to: $nbe, date: '2026-10-29', description: 'تحويل إلى البنك الأهلي');
    record($cib, TransactionKind::Income, '32000', category($workspace, 'salary'), '2026-10-28', description: 'راتب أكتوبر');
    record($usd, TransactionKind::Income, '180', category($workspace, 'freelance'), '2026-10-25', description: 'مشروع تصميم · عمل حر');
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->assertSet('month', '2026-10')
        ->assertSeeInOrder(['الدخل', '+40,730.00', 'المصروفات', '−2,100.00', 'الصافي', '+38,630.00', 'تحويلات (لا تُحسب)', '10,000.00'])
        ->assertSeeInOrder(['الجمعة 30 أكتوبر', '−2,100.00', 'سوبر ماركت', 'الخميس 29 أكتوبر', '0.00', 'تحويل · ليس مصروفًا', 'CIB ← البنك الأهلي', 'الأربعاء 28 أكتوبر', '+32,000.00', 'الأحد 25 أكتوبر', '+8,730.00'])
        ->assertSee('بسعر 48.5 وقت العملية = 8,730.00 ج.م')
        ->assertSee('+$ 180.00')
        ->assertSee('عرض 5 من 5 معاملة');
});

it('updates the list, the chip counts and the summary together when filters combine', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('50000')->create();
    record($nbe, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    record($nbe, TransactionKind::Expense, '500', category($workspace, 'groceries'), '2026-10-20', description: 'خضار');
    record($nbe, TransactionKind::Expense, '860', category($workspace, 'restaurants'), '2026-10-30', description: 'مطعم');
    record($nbe, TransactionKind::Income, '1000', category($workspace, 'freelance'), '2026-10-30', description: 'تصميم');
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->call('setKind', 'expense')
        ->set('category', category($workspace, 'groceries')->ulid)
        ->assertSet('counts', ['all' => 2, 'income' => 0, 'expense' => 2, 'transfer' => 0])
        ->assertSee('خضار')
        ->assertDontSee('مطعم')
        ->assertSee('−1,740.00')
        ->set('q', 'سوبر')
        ->assertSee('سوبر ماركت')
        ->assertDontSee('خضار')
        ->set('q', 'غير موجود')
        ->assertSee('لا نتائج لـ «غير موجود»')
        ->call('clearFilters')
        ->assertSee('مطعم');
});

it('pages by 25 and keeps a split day\'s full net', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('50000')->create();
    foreach (range(1, 30) as $index) {
        record($nbe, TransactionKind::Expense, '10', category($workspace, 'groceries'), '2026-10-30', description: "مصروف {$index}");
    }
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->assertSee('عرض 25 من 30 معاملة')
        ->assertSee('−300.00')
        ->call('gotoPage', 2)
        ->assertSee('عرض 5 من 30 معاملة')
        ->assertSee('−300.00');
});

it('shows the empty state and the scheduled subtitle', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])->assertSee('لا توجد معاملات بعد');

    record($nbe, TransactionKind::Expense, '3000', category($workspace, 'housing'), '2026-11-05', description: 'إيجار');

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->set('month', '2026-11')
        ->assertSee('مجدولة · 5 نوفمبر');
});

it('truncates long mixed-language descriptions in the row and keeps them whole on the detail page', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $long = str_repeat('Dinner عشاء عائلي في مطعم كبير ', 5);
    $transaction = record($nbe, TransactionKind::Expense, '100', category($workspace, 'restaurants'), '2026-10-30', description: $long);
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])->assertSeeHtml('truncate font-bold text-ink');
    $this->actingAs($workspace->owner)->get(route('transactions.show', [$workspace, $transaction]))->assertSee(trim(mb_substr($long, 0, 160)));
});
