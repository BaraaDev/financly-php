<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MoneyJson;
use App\Models\Debt;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\PartyStatement;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PartyStatementController extends Controller
{
    /**
     * A party's debt movements per currency, as on the web statement (FR-018).
     */
    public function __invoke(Request $request, Workspace $workspace, Party $party): JsonResponse
    {
        Gate::authorize('viewAny', Debt::class);

        $period = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $statements = PartyStatement::for(
            $workspace,
            $party,
            filled($period['from'] ?? null) ? CarbonImmutable::parse($period['from']) : null,
            filled($period['to'] ?? null) ? CarbonImmutable::parse($period['to']) : null,
        );

        return response()->json([
            'party' => ['id' => $party->ulid, 'name' => $party->name],
            'currencies' => array_map(fn (array $statement): array => [
                'currency' => $statement['currency'],
                'opening' => MoneyJson::of($statement['opening']),
                'rows' => array_map(fn (array $row): array => [
                    'date' => $row['date']->toDateString(),
                    'debt' => $row['debt'] ? ['id' => $row['debt']->ulid, 'title' => $row['debt']->title] : null,
                    'description' => $row['description'],
                    'debit' => MoneyJson::of($row['debit']),
                    'credit' => MoneyJson::of($row['credit']),
                    'balance' => MoneyJson::of($row['balance']),
                ], $statement['rows']),
                'closing' => MoneyJson::of($statement['closing']),
            ], $statements),
        ]);
    }
}
