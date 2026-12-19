<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A record with movements is archived, never deleted (FR-003, FR-015).
 */
class HasHistory extends RuntimeException {}
