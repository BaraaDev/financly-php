<?php

namespace App\Exceptions;

use App\Models\Transaction;
use RuntimeException;

/**
 * Someone saved this transaction after it was loaded; nothing was overwritten (FR-013).
 */
class StaleTransaction extends RuntimeException
{
    public function __construct(public readonly Transaction $latest)
    {
        parent::__construct(__('transactions.errors.stale'));
    }
}
