<?php

namespace App\Actions\Transactions;

use App\Exceptions\StaleTransaction;
use App\Ledger\LedgerPoster;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CorrectTransaction
{
    public function __construct(
        private LedgerPoster $poster,
        private RecordTransaction $recordTransaction,
    ) {}

    /**
     * Reverse the current entry on its own date and post the corrected one; the past is never rewritten (FR-009).
     * Saving a version older than the stored one is refused (FR-013).
     */
    public function handle(Transaction $transaction, TransactionData $data, int $expectedVersion, ?User $actor = null): Transaction
    {
        return DB::transaction(function () use ($transaction, $data, $expectedVersion, $actor): Transaction {
            $current = $this->lockCurrent($transaction, $expectedVersion);

            $entry = $current->journalEntry()->withoutGlobalScope('workspace')->sole();
            $this->poster->reverse($entry, $entry->posted_on, $actor);

            $current->fill([...$data->attributes(), 'version' => $current->version + 1, 'updated_by' => $actor?->id])->save();
            $this->recordTransaction->post($current, $actor);

            return $current->refresh();
        });
    }

    /**
     * Lock the stored row and refuse when someone saved it after the caller loaded it.
     */
    public static function lockCurrent(Transaction $transaction, int $expectedVersion): Transaction
    {
        $current = Transaction::query()->withoutGlobalScope('workspace')->lockForUpdate()->findOrFail($transaction->id);

        if ($current->version !== $expectedVersion) {
            throw new StaleTransaction($current);
        }

        return $current;
    }
}
