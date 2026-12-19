<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\TransactionFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionExportController extends Controller
{
    /**
     * Stream the filtered list as CSV with a UTF-8 byte order mark, so spreadsheet apps keep Arabic text (FR-020).
     */
    public function __invoke(Request $request, Workspace $workspace): StreamedResponse
    {
        Gate::authorize('export', Transaction::class);

        $filters = TransactionFilters::fromArray($request->validate(TransactionFilters::rules()));
        $period = $filters->from?->format('Y-m') ?? 'all';

        return response()->streamDownload(function () use ($filters, $workspace): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            $headers = __('transactions.export_headers');
            fputcsv($handle, array_values($headers));

            $filters->query($workspace)
                ->with(['moneyAccount', 'toMoneyAccount', 'category', 'party'])
                ->orderByDesc('occurred_on')
                ->orderByDesc('id')
                ->chunk(1000, function ($transactions) use ($handle): void {
                    foreach ($transactions as $transaction) {
                        fputcsv($handle, [
                            $transaction->occurred_on->toDateString(),
                            $transaction->kind->label(),
                            $transaction->description,
                            $transaction->category?->name(),
                            $transaction->moneyAccount->name,
                            $transaction->toMoneyAccount?->name,
                            $transaction->party?->name,
                            (string) $transaction->amount->getAmount(),
                            $transaction->currency,
                            (string) $transaction->base_amount->getAmount(),
                            $transaction->base_currency,
                            $transaction->note,
                        ]);
                    }
                });

            fclose($handle);
        }, "transactions-{$workspace->ulid}-{$period}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
