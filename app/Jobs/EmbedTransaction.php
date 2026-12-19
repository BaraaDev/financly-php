<?php

namespace App\Jobs;

use App\Actions\Transactions\EmbedTransactions;
use App\Models\Transaction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Keeps one transaction's embedding in step with its text, off the request that saved it.
 */
class EmbedTransaction implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [10, 60];

    public function __construct(public int $transactionId) {}

    /**
     * Execute the job. A transaction deleted in the meantime is simply not found.
     */
    public function handle(EmbedTransactions $embedTransactions): void
    {
        $embedTransactions->handle(
            Transaction::query()->withoutGlobalScope('workspace')->whereKey($this->transactionId)->get(),
        );
    }
}
