<?php

use App\Actions\Debts\LogFollowUp;
use App\Actions\Debts\PrepareReminder;
use App\Enums\FollowUpChannel;
use App\Livewire\Debts\FollowUpForm;
use App\Livewire\Debts\Index;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 12:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create(['name' => 'مساحتي']);
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي', 'phone' => '+20 100 123 4567']);
    $this->debt = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6, firstDueOn: '2026-11-05');
    enterAs($this->workspace, $this->workspace->owner);
});

it('logs a call with the next follow-up date', function () {
    Livewire::actingAs($this->workspace->owner)->test(FollowUpForm::class, ['workspace' => $this->workspace, 'debt' => $this->debt])
        ->call('open')
        ->set('channel', 'call')
        ->set('note', 'وعد بالدفع آخر الشهر')
        ->set('next_follow_up_on', '2026-11-03')
        ->call('save')
        ->assertHasNoErrors();

    $debt = $this->debt->refresh()->load('followUps');

    expect($debt->followUps)->toHaveCount(1)
        ->and($debt->followUps[0]->channel)->toBe(FollowUpChannel::Call)
        ->and($debt->nextFollowUpOn()->toDateString())->toBe('2026-11-03');

    $this->actingAs($this->workspace->owner)->get(route('debts.show', [$this->workspace, $debt]))->assertSee('وعد بالدفع آخر الشهر');
});

it('refuses a next follow-up date in the past', function () {
    Livewire::actingAs($this->workspace->owner)->test(FollowUpForm::class, ['workspace' => $this->workspace, 'debt' => $this->debt])
        ->call('open')
        ->set('next_follow_up_on', '2026-09-30')
        ->call('save')
        ->assertHasErrors('next_follow_up_on');
});

it('prepares the reminder in the user\'s language and logs it', function (string $locale, string $expected) {
    app()->setLocale($locale);

    $reminder = app(PrepareReminder::class)->handle($this->debt, $this->workspace->owner);

    expect($reminder['text'])->toContain('أحمد سامي')->toContain('2,000.00')->toContain($expected)
        ->and($reminder['share_url'])->toStartWith('https://wa.me/201001234567?text=')
        ->and($this->debt->followUps()->sole()->channel)->toBe(FollowUpChannel::Reminder);
})->with([
    'arabic' => ['ar', 'نوفمبر'],
    'english' => ['en', 'November'],
]);

it('marks the debts whose follow-up is due on the debts screen', function () {
    $later = lend($this->workspace, Party::factory()->for($this->workspace)->create(), '500', $this->nbe);
    app(LogFollowUp::class)->handle($this->debt, FollowUpChannel::Call, null, CarbonImmutable::parse('2026-11-03'), $this->workspace->owner);
    app(LogFollowUp::class)->handle($later, FollowUpChannel::Call, null, CarbonImmutable::parse('2026-11-10'), $this->workspace->owner);

    $this->travelTo(CarbonImmutable::parse('2026-11-03 09:00', 'Africa/Cairo'));
    $html = Livewire::actingAs($this->workspace->owner)->test(Index::class, ['workspace' => $this->workspace])->html();

    expect(substr_count($html, __('debts.follow_up_due')))->toBe(1)
        ->and($this->debt->refresh()->isFollowUpDue())->toBeTrue()
        ->and($later->refresh()->isFollowUpDue())->toBeFalse();
});
