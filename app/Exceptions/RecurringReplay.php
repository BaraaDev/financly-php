<?php

namespace App\Exceptions;

use RuntimeException;

/** Roll back the provisional rule before resolving the winning transaction. */
final class RecurringReplay extends RuntimeException {}
