<?php

use App\Enums\TransactionKind;
use App\Livewire\Dashboard;
use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('shows the add-first-account empty state for a workspace without accounts', function () {
    $workspace = Workspace::factory()->personal()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Dashboard::class, ['workspace' => $workspace])
        ->assertSee('أضف أول حساب')
        ->assertSee(route('onboarding.first-account', $workspace));
});

it('shows the figures, the chart with its text table, coming-soon cards and the latest transactions', function () {
    $workspace = Workspace::factory()->personal()->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->lowBalance('5000')->withOpeningBalance('5500')->create(['name' => 'البنك الأهلي · جاري']);
    $cib = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('1000')->create(['name' => 'CIB']);
    record($cib, TransactionKind::Income, '41200', category($workspace, 'salary'), '2026-10-28', description: 'راتب أكتوبر');
    record($cib, TransactionKind::Income, '38900', category($workspace, 'salary'), '2026-09-28', description: 'راتب سبتمبر');
    record($nbe, TransactionKind::Expense, '1240', category($workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    record($cib, TransactionKind::Transfer, '500', to: $nbe, date: '2026-10-29', description: 'تحويل');
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Dashboard::class, ['workspace' => $workspace])
        ->assertSeeInOrder(['صافي الثروة', 'المتاح في الحسابات', 'في 2 حسابات و 1 عملة', 'دخل الشهر', '+41,200', '▲ 6%', 'عن سبتمبر', 'مصروف الشهر', '−1,240'])
        ->assertSee('الدخل والمصروفات')
        ->assertSee('الدخل والمصروفات لكل شهر')
        ->assertSee('المديونيات')
        ->assertSee('قريبًا')
        ->assertSee('أين ذهبت مصروفات أكتوبر؟')
        ->assertSee('أقل من حد التنبيه')
        ->assertSeeInOrder(['آخر المعاملات', 'سوبر ماركت', 'تحويل · ليس مصروفًا', 'راتب أكتوبر'])
        ->set('latestKind', 'income')
        ->assertDontSee('سوبر ماركت')
        ->assertSee('راتب أكتوبر');
});

it('switches every month figure with the month selector', function () {
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->create();
    record($cib, TransactionKind::Income, '41200', category($workspace, 'salary'), '2026-10-28');
    record($cib, TransactionKind::Income, '38900', category($workspace, 'salary'), '2026-09-28');
    enterAs($workspace, $workspace->owner);

    Livewire::withQueryParams(['month' => '2026-09'])->actingAs($workspace->owner)->test(Dashboard::class, ['workspace' => $workspace])
        ->assertSet('month', '2026-09')
        ->assertSee('+38,900')
        ->assertSee('أين ذهبت مصروفات سبتمبر؟')
        ->assertDontSee('+41,200');
});

it('hides cards the member may not view', function () {
    $workspace = Workspace::factory()->business()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => 'accounts.view']);
    enterAs($workspace, $membership->user);

    Livewire::actingAs($membership->user)->test(Dashboard::class, ['workspace' => $workspace])
        ->assertDontSee('صافي الثروة')
        ->assertDontSee('أضف أول حساب')
        ->assertSee('دخل الشهر');
});

it('sends the header search to the transactions list', function () {
    $workspace = Workspace::factory()->personal()->create();

    $this->actingAs($workspace->owner)->get(route('dashboard', $workspace))
        ->assertOk()
        ->assertSee('action="'.route('transactions.index', $workspace).'"', false);
});
