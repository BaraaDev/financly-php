<?php

use App\Http\Controllers\Api\V1\ApplePayPaymentController;
use App\Http\Controllers\Api\V1\AttachmentController;
use App\Http\Controllers\Api\V1\AuthTokenController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DebtController;
use App\Http\Controllers\Api\V1\DebtFollowUpController;
use App\Http\Controllers\Api\V1\DebtPaymentController;
use App\Http\Controllers\Api\V1\ExchangeRateController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MoneyAccountController;
use App\Http\Controllers\Api\V1\PartyController;
use App\Http\Controllers\Api\V1\PartyStatementController;
use App\Http\Controllers\Api\V1\TransactionController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Middleware\RefuseLimitedTokens;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('auth/token', [AuthTokenController::class, 'store'])
        ->middleware('throttle:login')
        ->name('auth.token.store');

    // The one route a token made under Settings › Apple Pay opens. The iPhone's Shortcuts app posts each payment here.
    Route::post('workspaces/{workspace}/apple-pay', [ApplePayPaymentController::class, 'store'])
        ->middleware(['auth:sanctum', 'workspace.member'])
        ->name('apple-pay.store');

    Route::middleware(['auth:sanctum', RefuseLimitedTokens::class])->group(function (): void {
        Route::delete('auth/token', [AuthTokenController::class, 'destroy'])->name('auth.token.destroy');
        Route::get('me', MeController::class)->name('me');

        Route::prefix('workspaces/{workspace}')->middleware('workspace.member')->scopeBindings()->group(function (): void {
            Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
            Route::get('exchange-rates', ExchangeRateController::class)->name('exchange-rates.show');
            Route::get('parties', [PartyController::class, 'index'])->name('parties.index');

            Route::get('money-accounts', [MoneyAccountController::class, 'index'])->name('money-accounts.index');
            Route::post('money-accounts', [MoneyAccountController::class, 'store'])->name('money-accounts.store');
            Route::patch('money-accounts/{moneyAccount}', [MoneyAccountController::class, 'update'])->name('money-accounts.update');
            Route::post('money-accounts/{moneyAccount}/archive', [MoneyAccountController::class, 'archive'])->name('money-accounts.archive');
            Route::post('money-accounts/{moneyAccount}/restore', [MoneyAccountController::class, 'restore'])->name('money-accounts.restore');

            Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
            Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');

            Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
            Route::post('transactions', [TransactionController::class, 'store'])->name('transactions.store');
            Route::get('transactions/{transaction}', [TransactionController::class, 'show'])->name('transactions.show');
            Route::patch('transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
            Route::delete('transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');
            Route::post('transactions/{transaction}/attachments', [AttachmentController::class, 'store'])->name('transactions.attachments.store');

            Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');
            Route::delete('attachments/{attachment}', [AttachmentController::class, 'destroy'])->name('attachments.destroy');

            Route::get('debts', [DebtController::class, 'index'])->name('debts.index');
            Route::post('debts', [DebtController::class, 'store'])->name('debts.store');
            Route::get('debts/{debt}', [DebtController::class, 'show'])->name('debts.show');
            Route::post('debts/{debt}/payments', [DebtPaymentController::class, 'store'])->name('debts.payments.store');
            Route::delete('debt-payments/{payment}', [DebtPaymentController::class, 'destroy'])->name('debt-payments.destroy');
            Route::post('debts/{debt}/follow-ups', [DebtFollowUpController::class, 'store'])->name('debts.follow-ups.store');
            Route::get('parties/{party}/statement', PartyStatementController::class)->name('parties.statement');

            Route::get('dashboard', DashboardController::class)->name('dashboard');
        });
    });
});
