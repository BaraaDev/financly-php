<?php

namespace App\Actions\Transactions;

use App\Ledger\LedgerPoster;
use App\Ledger\Rules\TransactionPostingRule;
use App\Models\JournalEntry;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Finance\RequestFingerprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class RecordTransaction
{
    public function __construct(
        private LedgerPoster $poster,
        private TransactionPostingRule $rule,
    ) {}

    /**
     * Record income, an expense or a transfer and post it (FR-006, FR-008).
     * Repeating a client request id returns the first transaction instead of recording again (FR-032).
     * The returned model's wasRecentlyCreated is false for a replay.
     */
    public function handle(Workspace $workspace, TransactionData $data, ?User $actor = null, ?string $clientRequestId = null, ?RecurringRule $recurringRule = null, ?array $repeat = null): Transaction
    {
        $fingerprint = $clientRequestId !== null ? RequestFingerprint::transaction($data, $actor?->id, $repeat) : null;
        if ($clientRequestId !== null && ($existing = $this->replay($workspace, $clientRequestId, $fingerprint)) !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($workspace, $data, $actor, $clientRequestId, $recurringRule, $fingerprint): Transaction {
                $transaction = Transaction::query()->create([
                    ...$data->attributes(),
                    'workspace_id' => $workspace->id,
                    'rate' => '1',
                    'base_amount_minor' => 0,
                    'base_currency' => $workspace->base_currency,
                    'recurring_rule_id' => $recurringRule?->id,
                    'client_request_id' => $clientRequestId,
                    'request_fingerprint' => $fingerprint,
                    'version' => 1,
                    'attachments_count' => 0,
                    'created_by' => $actor?->id,
                ]);

                $this->post($transaction, $actor);

                return $transaction;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $clientRequestId !== null && RequestFingerprint::isKeyViolation($exception, 'transactions')
                ? $this->replay($workspace, $clientRequestId, $fingerprint) ?? throw $exception
                : throw $exception;
        }
    }

    /**
     * Post the transaction's current values and remember the entry and base amount it produced.
     */
    public function post(Transaction $transaction, ?User $actor = null): JournalEntry
    {
        $transaction->unsetRelations();
        $entry = $this->poster->post($this->rule->requestFor($transaction, $actor));
        $moneyLine = $entry->lines->firstWhere('ledger_account_id', $transaction->moneyAccount->ledger_account_id);

        $transaction->forceFill([
            'journal_entry_id' => $entry->id,
            'base_amount_minor' => $moneyLine->base_amount_minor,
            'rate' => (string) $moneyLine->rate,
        ])->saveQuietly();

        return $entry;
    }

    public function replay(Workspace $workspace, string $clientRequestId, string $fingerprint): ?Transaction
    {
        $existing = Transaction::query()
            ->withoutGlobalScope('workspace')
            ->withTrashed()
            ->where('workspace_id', $workspace->id)
            ->where('client_request_id', $clientRequestId)
            ->first();
        if ($existing !== null) {
            RequestFingerprint::verify($existing, $fingerprint);
        }

        return $existing;
    }
}
