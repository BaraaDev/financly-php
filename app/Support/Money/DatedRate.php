<?php

namespace App\Support\Money;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * An exchange rate together with the day it was set for.
 */
final readonly class DatedRate
{
    public function __construct(
        public BigDecimal $rate,
        public CarbonImmutable $effectiveOn,
    ) {}
}
