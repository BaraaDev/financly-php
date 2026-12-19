<?php

namespace App\Actions\Transactions;

use App\Models\Transaction;
use App\Models\TransactionEmbedding;
use App\Support\Search\Embeddings;
use Illuminate\Database\Eloquent\Collection;

class EmbedTransactions
{
    public function __construct(private Embeddings $embeddings) {}

    /**
     * Store the meaning of each transaction's text for search by meaning.
     * Text that has not changed since its last embedding is skipped, and text without a meaning keeps no embedding.
     *
     * @param  Collection<int, Transaction>  $transactions
     * @return int the number of embeddings written
     */
    public function handle(Collection $transactions): int
    {
        $transactions->loadMissing(['category.parent', 'party', 'embedding:id,transaction_id,content_hash']);

        $changed = $transactions
            ->filter(fn (Transaction $transaction): bool => $transaction->embedding?->content_hash !== $this->hashOf($transaction))
            ->values();

        if ($changed->isEmpty()) {
            return 0;
        }

        $vectors = $this->embeddings->embed($changed->map($this->textOf(...))->all());

        $written = 0;

        foreach ($changed as $index => $transaction) {
            if ($vectors[$index] === null) {
                $transaction->embedding?->delete();

                continue;
            }

            TransactionEmbedding::query()->updateOrCreate(
                ['transaction_id' => $transaction->id],
                ['embedding' => $vectors[$index], 'content_hash' => $this->hashOf($transaction)],
            );
            $written++;
        }

        return $written;
    }

    /**
     * What a transaction says: its description and note, its category (with the parent, in both languages) and the person.
     */
    public function textOf(Transaction $transaction): string
    {
        return collect([
            $transaction->description,
            $transaction->note,
            $transaction->category?->name_ar,
            $transaction->category?->name_en,
            $transaction->category?->parent?->name_ar,
            $transaction->category?->parent?->name_en,
            $transaction->party?->name,
        ])->map(fn (?string $part): string => trim((string) $part))->filter(fn (string $part): bool => $part !== '')->unique()->implode("\n");
    }

    /**
     * Changes with the text or the model, so either one makes the stored embedding stale.
     */
    private function hashOf(Transaction $transaction): string
    {
        return hash('sha256', $this->embeddings->model()."\n".$this->textOf($transaction));
    }
}
