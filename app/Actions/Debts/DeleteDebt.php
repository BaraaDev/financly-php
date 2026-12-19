<?php

namespace App\Actions\Debts;

use App\Ledger\LedgerPoster;
use App\Models\Debt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteDebt
{
    public function __construct(private LedgerPoster $poster) {}

    /**
     * Only a debt with no payments can be deleted: its opening entry is reversed on its own date (research R7).
     */
    public function handle(Debt $debt, ?User $actor = null): void
    {
        DB::transaction(function () use ($debt, $actor): void {
            $current = Debt::query()->withoutGlobalScope('workspace')->lockForUpdate()->findOrFail($debt->id);

            if ($current->payments()->exists()) {
                throw ValidationException::withMessages(['debt' => __('debts.errors.has_payments')]);
            }

            $entry = $current->journalEntry()->withoutGlobalScope('workspace')->first();

            if ($entry !== null) {
                $this->poster->reverse($entry, $entry->posted_on, $actor);
            }

            $current->delete();
        });
    }
}
