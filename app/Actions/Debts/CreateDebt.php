<?php

namespace App\Actions\Debts;

use App\Ledger\LedgerPoster;
use App\Ledger\Rules\DebtPostingRule;
use App\Models\Debt;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateDebt
{
    public function __construct(
        private LedgerPoster $poster,
        private DebtPostingRule $rule,
        private AddDebtDocument $documents,
    ) {}

    /**
     * Record a debt with its schedule and post the opening entry (FR-001, FR-003, FR-004).
     * Repeating a client request id returns the first debt instead of recording again (SC-005).
     *
     * @param  list<UploadedFile>  $documents
     */
    public function handle(Workspace $workspace, DebtData $data, ?User $actor = null, ?string $clientRequestId = null, array $documents = []): Debt
    {
        if ($clientRequestId !== null && ($existing = $this->findByRequestId($workspace, $clientRequestId)) !== null) {
            return $existing;
        }

        $installments = $data->installments();
        $this->ensureScheduleAddsUp($data, $installments);

        try {
            return DB::transaction(function () use ($workspace, $data, $actor, $clientRequestId, $installments, $documents): Debt {
                $debt = Debt::query()->create([
                    ...$data->attributes(),
                    'workspace_id' => $workspace->id,
                    'client_request_id' => $clientRequestId,
                    'created_by' => $actor?->id,
                ]);

                foreach ($installments as $row) {
                    $debt->allInstallments()->create([
                        'sequence' => $row['sequence'],
                        'due_on' => $row['due_on']->toDateString(),
                        'principal_minor' => $row['principal_minor'],
                        'interest_minor' => $row['interest_minor'],
                    ]);
                }

                $entry = $this->poster->post($this->rule->opening($debt, $actor));
                $debt->forceFill(['journal_entry_id' => $entry->id])->saveQuietly();

                foreach ($documents as $document) {
                    $this->documents->handle($debt, $document, $actor);
                }

                return $debt;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $clientRequestId !== null
                ? $this->findByRequestId($workspace, $clientRequestId) ?? throw $exception
                : throw $exception;
        }
    }

    /**
     * @param  list<array{sequence: int, due_on: CarbonImmutable, principal_minor: int, interest_minor: int}>  $installments
     */
    private function ensureScheduleAddsUp(DebtData $data, array $installments): void
    {
        $sum = array_sum(array_column($installments, 'principal_minor'));
        $negative = array_filter($installments, fn (array $row): bool => $row['principal_minor'] < 0 || $row['interest_minor'] < 0);

        if ($sum !== $data->principal->getMinorAmount()->toInt() || $negative !== []) {
            throw ValidationException::withMessages(['schedule' => __('debts.errors.schedule_sum')]);
        }
    }

    private function findByRequestId(Workspace $workspace, string $clientRequestId): ?Debt
    {
        return Debt::query()
            ->withoutGlobalScope('workspace')
            ->withTrashed()
            ->where('workspace_id', $workspace->id)
            ->where('client_request_id', $clientRequestId)
            ->first();
    }
}
