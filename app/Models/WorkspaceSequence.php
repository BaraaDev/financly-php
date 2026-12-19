<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Gap-free per-workspace counters. Always read with lockForUpdate() inside the transaction that uses the number.
 */
#[Fillable(['workspace_id', 'key', 'next_value'])]
class WorkspaceSequence extends Model {}
