<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\PartyStatementExportController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\TransactionExportController;
use App\Livewire\Accounts\Index as Accounts;
use App\Livewire\ApplePay\Setup as ApplePaySetup;
use App\Livewire\Audit\Index as AuditLog;
use App\Livewire\Categories\Index as Categories;
use App\Livewire\Currencies\Rates;
use App\Livewire\Dashboard;
use App\Livewire\Debts\Index as Debts;
use App\Livewire\Debts\Show as ShowDebt;
use App\Livewire\Invitations\Accept as AcceptInvitation;
use App\Livewire\Ledger\ChartOfAccounts;
use App\Livewire\Ledger\Entries;
use App\Livewire\Ledger\Periods;
use App\Livewire\Ledger\TrialBalance;
use App\Livewire\Members\Index as Members;
use App\Livewire\Onboarding\FirstAccount;
use App\Livewire\Parties\Index as Parties;
use App\Livewire\Parties\Statement as PartyStatement;
use App\Livewire\Settings\Security;
use App\Livewire\Settings\Show as Settings;
use App\Livewire\Transactions\Index as Transactions;
use App\Livewire\Transactions\Show as ShowTransaction;
use App\Livewire\Workspaces\Create as CreateWorkspace;
use App\Models\MoneyAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// No public page yet (roadmap N builds the landing page): guests sign in, members go home.
Route::get('/', fn () => auth()->check() ? redirect()->route('home') : redirect()->route('login'));

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/home', function (Request $request) {
        $workspace = $request->user()->defaultWorkspace ?? $request->user()->workspaces()->first();

        if ($workspace === null) {
            return redirect()->route('onboarding');
        }

        // Offer the first-account step once, until the owner adds an account or skips it (specs/006 FR-007).
        $offerFirstAccount = $workspace->isOwnedBy($request->user())
            && ! session()->has('onboarding.skipped.'.$workspace->ulid)
            && ! MoneyAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->exists()
            && ! $workspace->hasLedgerEntries();

        return $offerFirstAccount
            ? redirect()->route('onboarding.first-account', $workspace)
            : redirect()->route('dashboard', $workspace);
    })->name('home');

    Route::livewire('/onboarding', CreateWorkspace::class)->name('onboarding');
    Route::livewire('/workspaces/create', CreateWorkspace::class)->name('workspaces.create');
    Route::livewire('/settings', Settings::class)->name('settings');
    Route::livewire('/settings/security', Security::class)->name('settings.security');
    Route::post('/preferences', PreferencesController::class)->name('preferences.update');
    Route::livewire('/invitations/{token}', AcceptInvitation::class)->name('invitations.accept');

    Route::prefix('/w/{workspace}')->middleware('workspace.member')->group(function (): void {
        Route::livewire('/', Dashboard::class)->name('dashboard');
        Route::livewire('/welcome/first-account', FirstAccount::class)->name('onboarding.first-account');
        Route::livewire('/accounts', Accounts::class)->name('accounts.index');
        Route::livewire('/categories', Categories::class)->name('categories.index');
        Route::livewire('/transactions', Transactions::class)->name('transactions.index');
        Route::get('/transactions/export', TransactionExportController::class)->name('transactions.export');
        Route::livewire('/transactions/{transaction}', ShowTransaction::class)->name('transactions.show');
        Route::livewire('/debts', Debts::class)->name('debts.index');
        Route::livewire('/debts/{debt}', ShowDebt::class)->name('debts.show');
        Route::livewire('/parties/{party}/statement', PartyStatement::class)->name('parties.statement');
        Route::get('/parties/{party}/statement/export', PartyStatementExportController::class)->name('parties.statement.export');
        Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
        Route::livewire('/members', Members::class)->name('members.index');
        Route::livewire('/exchange-rates', Rates::class)->name('currencies.rates');
        Route::livewire('/apple-pay', ApplePaySetup::class)->name('apple-pay.setup');
        Route::livewire('/parties', Parties::class)->name('parties.index');
        Route::livewire('/ledger', Entries::class)->name('ledger.entries');
        Route::livewire('/ledger/trial-balance', TrialBalance::class)->name('ledger.trial-balance');
        Route::livewire('/ledger/accounts', ChartOfAccounts::class)->name('ledger.accounts');
        Route::livewire('/ledger/periods', Periods::class)->name('ledger.periods');
        Route::livewire('/audit', AuditLog::class)->name('audit.index');
    });
});
