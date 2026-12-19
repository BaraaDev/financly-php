<?php

namespace App\Http\Controllers;

use App\Models\Debt;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\PartyStatement;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartyStatementExportController extends Controller
{
    /**
     * Stream a party's statement as CSV with a UTF-8 byte order mark: the same rows as the screen (FR-018, research R9).
     */
    public function __invoke(Request $request, Workspace $workspace, Party $party): StreamedResponse
    {
        Gate::authorize('viewAny', Debt::class);

        $period = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = filled($period['from'] ?? null) ? CarbonImmutable::parse($period['from']) : null;
        $to = filled($period['to'] ?? null) ? CarbonImmutable::parse($period['to']) : null;
        $statements = PartyStatement::for($workspace, $party, $from, $to);

        return response()->streamDownload(function () use ($statements): void {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, array_values(__('debts.statement.export_headers')));

            foreach ($statements as $statement) {
                fputcsv($handle, ['', '', __('debts.statement.opening'), '', '', (string) $statement['opening']->getAmount(), $statement['currency']]);

                foreach ($statement['rows'] as $row) {
                    fputcsv($handle, [
                        $row['date']->toDateString(),
                        $row['debt']?->title,
                        $row['description'],
                        $row['debit'] ? (string) $row['debit']->getAmount() : '',
                        $row['credit'] ? (string) $row['credit']->getAmount() : '',
                        (string) $row['balance']->getAmount(),
                        $statement['currency'],
                    ]);
                }

                fputcsv($handle, ['', '', __('debts.statement.closing'), '', '', (string) $statement['closing']->getAmount(), $statement['currency']]);
            }

            fclose($handle);
        }, "statement-{$party->ulid}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
