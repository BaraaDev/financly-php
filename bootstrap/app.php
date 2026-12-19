<?php

use App\Exceptions\StaleTransaction;
use App\Http\Middleware\BlockClients;
use App\Http\Middleware\EnsureWorkspaceMember;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackUserSession;
use App\Http\Resources\TransactionResource;
use App\Ledger\Exceptions\InvalidPostingAccount;
use App\Ledger\Exceptions\LedgerException;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\Exceptions\UnbalancedEntry;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'workspace.member' => EnsureWorkspaceMember::class,
        ]);

        $middleware->prepend(BlockClients::class);
        $middleware->web(append: [SetLocale::class, TrackUserSession::class]);
        $middleware->api(append: [SetLocale::class]);

        // Resolve the workspace before route model binding, so nested bindings are scoped to it.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureWorkspaceMember::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Ledger refusals reach the API as 422 with a stable code the mobile app can translate (specs/004 research R12).
        $exceptions->render(function (LedgerException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $details = match (true) {
                $exception instanceof PeriodClosed => ['code' => 'period_closed', 'period' => $exception->period, 'reopeners' => $exception->reopeners],
                $exception instanceof MissingExchangeRate => ['code' => 'missing_exchange_rate', 'from' => $exception->from, 'to' => $exception->to, 'date' => $exception->date],
                $exception instanceof InvalidPostingAccount => ['code' => 'invalid_posting_account', 'account' => $exception->account],
                $exception instanceof UnbalancedEntry => ['code' => 'unbalanced_entry'],
                default => ['code' => 'ledger_error'],
            };

            return response()->json(['message' => $exception->getMessage(), ...$details], 422);
        });

        $exceptions->render(function (StaleTransaction $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'stale_version',
                'latest' => TransactionResource::make($exception->latest)->resolve($request),
            ], 409);
        });
    })->create();
