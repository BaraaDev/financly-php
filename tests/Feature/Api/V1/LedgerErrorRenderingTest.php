<?php

use App\Ledger\Exceptions\InvalidPostingAccount;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\Exceptions\UnbalancedEntry;
use App\Models\FinancialPeriod;
use App\Models\Workspace;
use Illuminate\Support\Facades\Route;

it('renders ledger refusals for the API as 422 with a stable code', function (Closure $throw, array $expected) {
    Route::get('api/v1/test-ledger-error', fn () => throw $throw());

    $this->getJson('api/v1/test-ledger-error')->assertStatus(422)->assertJson($expected)->assertJsonStructure(['message']);
})->with([
    'period closed' => [function () {
        $workspace = Workspace::factory()->personal()->create();
        $period = FinancialPeriod::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->firstOrFail();

        return PeriodClosed::for($period, 'محمد علي');
    }, ['code' => 'period_closed', 'reopeners' => 'محمد علي']],
    'missing rate' => [fn () => new MissingExchangeRate('USD', 'EGP', '2026-10-30'), ['code' => 'missing_exchange_rate', 'from' => 'USD', 'to' => 'EGP', 'date' => '2026-10-30']],
    'invalid account' => [fn () => InvalidPostingAccount::for('CIB'), ['code' => 'invalid_posting_account', 'account' => 'CIB']],
    'unbalanced' => [fn () => new UnbalancedEntry(egp('10')), ['code' => 'unbalanced_entry']],
]);
