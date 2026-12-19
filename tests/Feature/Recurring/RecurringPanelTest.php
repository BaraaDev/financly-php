<?php

use App\Enums\TransactionKind;
use App\Livewire\Dashboard;
use App\Livewire\Recurring\Panel;
use App\Livewire\Transactions\Form;
use App\Livewire\Transactions\Index;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-28 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('50000')->create();
    enterAs($this->workspace, $this->workspace->owner);
});

it('creates a rule from the form, recording the first entry now', function () {
    Livewire::actingAs($this->workspace->owner)->test(Form::class, ['workspace' => $this->workspace])
        ->call('open')
        ->set('form.amount', '1450')
        ->call('pickCategory', category($this->workspace, 'housing')->ulid)
        ->set('form.description', 'فاتورة الكهرباء')
        ->set('form.repeat', true)
        ->set('form.repeat_frequency', 'monthly')
        ->set('form.repeat_end_mode', 'after_count')
        ->set('form.repeat_max', 12)
        ->set('form.repeat_mode', 'confirm')
        ->call('save')
        ->assertHasNoErrors();

    $rule = RecurringRule::query()->sole();

    expect($rule)->max_occurrences->toBe(12)->next_due_on->toDateString()->toBe('2026-11-28')
        ->and(Transaction::query()->sole()->recurring_rule_id)->toBe($rule->id);
});

it('lists waiting entries for approval, editing or skipping, on the transactions page and the dashboard', function () {
    $rule = RecurringRule::factory()->forAccount($this->nbe)->confirmFirst()->monthly(28, '2026-10')->create();
    $this->artisan('financly:run-recurring')->assertSuccessful();
    $waiting = RecurringOccurrence::query()->waiting()->sole();

    Livewire::actingAs($this->workspace->owner)->test(Dashboard::class, ['workspace' => $this->workspace])->assertSeeLivewire(Panel::class);
    Livewire::actingAs($this->workspace->owner)->test(Index::class, ['workspace' => $this->workspace])->assertSeeLivewire(Panel::class);

    Livewire::actingAs($this->workspace->owner)->test(Panel::class, ['workspace' => $this->workspace])
        ->assertSee('قادمة وبانتظار التأكيد')
        ->assertSee('فاتورة الكهرباء')
        ->assertSee('مستحقة 28 أكتوبر')
        ->call('editThenApprove', $waiting->id)
        ->assertDispatched('open-transaction-form', occurrence: $waiting->id);

    Livewire::actingAs($this->workspace->owner)->test(Form::class, ['workspace' => $this->workspace])
        ->call('open', occurrence: $waiting->id)
        ->assertSet('form.amount', '1450.00')
        ->assertSet('form.occurred_on', '2026-10-28')
        ->set('form.amount', '1520')
        ->call('save')
        ->assertHasNoErrors();

    expect($waiting->refresh()->transaction->amount_minor)->toBe(152_000)
        ->and($rule->refresh()->next_due_on->toDateString())->toBe('2026-11-28');
});

it('approves and skips from the panel and shows the pause reason', function () {
    RecurringRule::factory()->forAccount($this->nbe)->confirmFirst()->monthly(28, '2026-10')->create();
    $paused = RecurringRule::factory()->forAccount($this->nbe)->paused('account_archived')->create();
    $this->artisan('financly:run-recurring')->assertSuccessful();
    $waiting = RecurringOccurrence::query()->waiting()->sole();

    Livewire::actingAs($this->workspace->owner)->test(Panel::class, ['workspace' => $this->workspace])
        ->assertSee('الحساب مؤرشف. استعده أو عدّل القاعدة لتستأنف.')
        ->call('approve', $waiting->id)
        ->assertDispatched('transaction-saved')
        ->assertDontSee('مستحقة 28 أكتوبر')
        ->call('pause', $paused->ulid)
        ->call('stop', $paused->ulid);

    expect($paused->refresh()->isFinished())->toBeTrue();
});

it('shows the recurring chip and subtitle in the transactions list', function () {
    $rule = RecurringRule::factory()->forAccount($this->nbe)->monthly(28, '2026-10')->create();
    $this->artisan('financly:run-recurring')->assertSuccessful();
    record($this->nbe, TransactionKind::Expense, '50', category($this->workspace, 'groceries'), '2026-10-27', description: 'خبز');

    Livewire::actingAs($this->workspace->owner)->test(Index::class, ['workspace' => $this->workspace])
        ->assertSee('متكرر شهريًا')
        ->set('recurring', true)
        ->assertSee('فاتورة الكهرباء')
        ->assertDontSee('خبز');
});

it('lets members who may only record approve entries but not manage others\' rules', function () {
    $family = Workspace::factory()->family()->create();
    $account = MoneyAccount::factory()->for($family)->bank()->create();
    $rule = RecurringRule::factory()->forAccount($account)->confirmFirst()->create();
    $member = Membership::factory()->inWorkspace($family)->role('family_member')->create()->user;
    enterAs($family, $member);

    Livewire::actingAs($member)->test(Panel::class, ['workspace' => $family])
        ->call('pause', $rule->ulid)
        ->assertForbidden();
});
