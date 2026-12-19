<?php

namespace App\Actions\Currencies;

use App\Enums\RateSource;
use App\Models\ExchangeRate;
use App\Models\ExchangeRateFetch;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Money\ExchangeRates;
use App\Support\Money\ExchangeRateSource;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SyncExchangeRates
{
    public function __construct(private ExchangeRateSource $source) {}

    /**
     * Save today's automatic rate from each foreign currency a workspace uses to its base currency (specs/005 FR-001–FR-008).
     * Manual rates are never changed; a failed fetch changes nothing.
     */
    public function handle(): ExchangeRateFetch
    {
        try {
            $fetched = $this->source->fetch();
        } catch (RuntimeException $exception) {
            Log::warning('Exchange rate fetch failed', ['reason' => $exception->getMessage()]);

            return ExchangeRateFetch::query()->create([
                'status' => ExchangeRateFetch::FAILED,
                'error' => mb_substr($exception->getMessage(), 0, 500),
            ]);
        }

        $today = Clock::today()->toDateString();

        $saved = DB::transaction(function () use ($fetched, $today): int {
            $saved = 0;

            foreach ($this->pairsByWorkspace() as $workspaceId => [$base, $currencies]) {
                foreach ($currencies as $currency) {
                    $rate = $this->crossRate($fetched['rates'], $currency, $base);

                    if ($rate !== null) {
                        $saved += $this->saveAutomatic($workspaceId, $currency, $base, $rate, $today);
                    }
                }
            }

            return $saved;
        });

        return ExchangeRateFetch::query()->create([
            'status' => ExchangeRateFetch::SUCCEEDED,
            'source_updated_at' => $fetched['updated_at'],
            'rates_saved' => $saved,
        ]);
    }

    /**
     * Active workspaces with the foreign currencies of their active money accounts.
     *
     * @return array<int, array{0: string, 1: list<string>}>
     */
    private function pairsByWorkspace(): array
    {
        $bases = Workspace::query()->notArchived()->pluck('base_currency', 'id');

        return MoneyAccount::query()
            ->withoutGlobalScope('workspace')
            ->whereNull('archived_at')
            ->whereIn('workspace_id', $bases->keys())
            ->distinct()
            ->get(['workspace_id', 'currency'])
            ->filter(fn (MoneyAccount $account): bool => $account->currency !== $bases[$account->workspace_id])
            ->groupBy('workspace_id')
            ->map(fn ($accounts, int $workspaceId): array => [$bases[$workspaceId], $accounts->pluck('currency')->unique()->values()->all()])
            ->all();
    }

    /**
     * @param  array<string, BigDecimal>  $usdRates
     */
    private function crossRate(array $usdRates, string $from, string $to): ?BigDecimal
    {
        if (! isset($usdRates[$from], $usdRates[$to])) {
            return null;
        }

        return $usdRates[$to]->dividedBy($usdRates[$from], ExchangeRates::SCALE, RoundingMode::HalfEven);
    }

    /**
     * Create today's automatic rate or refresh it; a manual rate for the same day is left alone.
     */
    private function saveAutomatic(int $workspaceId, string $from, string $to, BigDecimal $rate, string $today): int
    {
        $match = ['workspace_id' => $workspaceId, 'from_currency' => $from, 'to_currency' => $to];

        $existing = ExchangeRate::query()->withoutGlobalScope('workspace')->where($match)->whereDate('effective_on', $today)->first();

        if ($existing === null) {
            try {
                // A savepoint, so a run that lost the race does not abort the whole transaction on Postgres.
                DB::transaction(fn () => ExchangeRate::query()->create([...$match, 'effective_on' => $today, 'rate' => (string) $rate, 'source' => RateSource::Automatic]));
            } catch (UniqueConstraintViolationException) {
                return 0;
            }

            return 1;
        }

        if ($existing->source !== RateSource::Automatic) {
            return 0;
        }

        if (BigDecimal::of($existing->rate)->isEqualTo($rate)) {
            return 0;
        }

        $existing->update(['rate' => (string) $rate]);

        return 1;
    }
}
