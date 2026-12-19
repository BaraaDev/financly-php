<?php

namespace App\Support\Money;

use App\Models\ExchangeRate;
use App\Models\Workspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Dated exchange rates of a workspace. A rate applies to its exact day; the inverse pair is used when needed (FR-021, FR-023).
 */
class ExchangeRates
{
    public const SCALE = 10;

    public function rateFor(Workspace $workspace, string $from, string $to, CarbonInterface $on): ?BigDecimal
    {
        if ($from === $to) {
            return BigDecimal::one();
        }

        $direct = $this->find($workspace, $from, $to, $on);

        if ($direct !== null) {
            return BigDecimal::of($direct->rate)->toScale(self::SCALE, RoundingMode::HalfEven);
        }

        $inverse = $this->find($workspace, $to, $from, $on);

        if ($inverse !== null) {
            return BigDecimal::one()->dividedBy($inverse->rate, self::SCALE, RoundingMode::HalfEven);
        }

        return null;
    }

    /**
     * The most recent rate on or before a date, for valuing balances (specs/004 research R2). Never used for posting.
     */
    public function latestOnOrBefore(Workspace $workspace, string $from, string $to, CarbonInterface $on): ?DatedRate
    {
        if ($from === $to) {
            return new DatedRate(BigDecimal::one(), CarbonImmutable::parse($on->toDateString()));
        }

        $latest = $this->latest($workspace, $from, $to, $on)
            ->unionAll($this->latest($workspace, $to, $from, $on))
            ->get();
        $direct = $latest->firstWhere('from_currency', $from);
        $inverse = $latest->firstWhere('from_currency', $to);

        if ($direct !== null && ($inverse === null || $direct->effective_on->gte($inverse->effective_on))) {
            return new DatedRate(BigDecimal::of($direct->rate)->toScale(self::SCALE, RoundingMode::HalfEven), $direct->effective_on);
        }

        if ($inverse !== null) {
            return new DatedRate(BigDecimal::one()->dividedBy($inverse->rate, self::SCALE, RoundingMode::HalfEven), $inverse->effective_on);
        }

        return null;
    }

    /**
     * @return Builder<ExchangeRate>
     */
    private function latest(Workspace $workspace, string $from, string $to, CarbonInterface $on): Builder
    {
        return ExchangeRate::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('from_currency', $from)
            ->where('to_currency', $to)
            ->whereDate('effective_on', '<=', $on->toDateString())
            ->orderByDesc('effective_on')
            ->limit(1);
    }

    private function find(Workspace $workspace, string $from, string $to, CarbonInterface $on): ?ExchangeRate
    {
        return ExchangeRate::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('from_currency', $from)
            ->where('to_currency', $to)
            ->whereDate('effective_on', $on->toDateString())
            ->first();
    }
}
