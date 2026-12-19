<?php

namespace App\Actions\Transactions;

use App\Ledger\LedgerPoster;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteTransaction
{
    public function __construct(private LedgerPoster $poster) {}

    /**
     * Reverse the entry on the transaction's own date, so its month totals drop, then hide it (FR-009, plan D1).
     */
    public function handle(Transaction $transaction, int $expectedVersion, ?User $actor = null): void
    {
        DB::transaction(function () use ($transaction, $expectedVersion, $actor): void {
            $current = CorrectTransaction::lockCurrent($transaction, $expectedVersion);

            $entry = $current->journalEntry()->withoutGlobalScope('workspace')->sole();
            $this->poster->reverse($entry, $entry->posted_on, $actor);

            $current->forceFill(['updated_by' => $actor?->id])->save();
            $current->delete();
        });
    }
}
