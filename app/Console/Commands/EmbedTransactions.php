<?php

namespace App\Console\Commands;

use App\Actions\Transactions\EmbedTransactions as EmbedTransactionsAction;
use App\Models\Transaction;
use App\Support\Search\Embeddings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

#[Signature('financly:embed-transactions')]
#[Description('Embed every transaction whose text is new or changed since its last embedding, for search by meaning')]
class EmbedTransactions extends Command
{
    /**
     * Execute the console command. Safe to run again: unchanged transactions are skipped.
     */
    public function handle(Embeddings $embeddings, EmbedTransactionsAction $embedTransactions): int
    {
        if (! $embeddings->enabled()) {
            $this->warn('Search by meaning is off: set SEMANTIC_SEARCH_ENABLED=true to turn it on.');

            return self::SUCCESS;
        }

        $embedded = 0;

        try {
            Transaction::query()
                ->withoutGlobalScope('workspace')
                ->chunkById(100, function (Collection $transactions) use ($embedTransactions, &$embedded): void {
                    $embedded += $embedTransactions->handle($transactions);
                });
        } catch (ConnectionException|RequestException $exception) {
            $this->error("Embedding stopped after {$embedded} transactions: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->info("Embedded {$embedded} transactions.");

        return self::SUCCESS;
    }
}
