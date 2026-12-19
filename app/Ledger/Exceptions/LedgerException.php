<?php

namespace App\Ledger\Exceptions;

use RuntimeException;

/**
 * Every ledger rule violation; messages are translated for the user (contracts/ledger-poster.md).
 */
abstract class LedgerException extends RuntimeException {}
