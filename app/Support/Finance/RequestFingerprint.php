<?php

namespace App\Support\Finance;

use App\Actions\Transactions\TransactionData;
use App\Exceptions\ReplayConflict;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

final class RequestFingerprint
{
    /** @param list<string|null> $fields */
    public static function encode(array $fields): string
    {
        $bytes = '';
        foreach ($fields as $field) {
            $bytes .= $field === null || $field === '' ? '-;' : strlen($field).':'.$field.';';
        }

        return 'v1:'.hash('sha256', $bytes);
    }

    /** @param array{frequency:string,interval?:?int,end_mode:string,ends_on?:?string,max_occurrences?:?int,mode:string}|null $repeat */
    public static function transaction(TransactionData $data, ?int $actor, ?array $repeat): string
    {
        $end = $repeat['end_mode'] ?? null;

        return self::encode([
            'transaction', (string) $actor, $data->kind->value, $data->occurredOn->toDateString(),
            strtolower($data->moneyAccount->ulid), $data->moneyAccount->currency, (string) $data->amount->getMinorAmount(),
            $data->toMoneyAccount ? strtolower($data->toMoneyAccount->ulid) : null,
            $data->toAmount ? (string) $data->toAmount->getMinorAmount() : null,
            $data->category ? strtolower($data->category->ulid) : null, $data->party ? strtolower($data->party->ulid) : null,
            trim($data->description ?? ''), trim($data->note ?? ''), $repeat['frequency'] ?? null,
            $repeat ? (string) (int) ($repeat['interval'] ?? 1) : null, $end,
            $end === 'on_date' ? CarbonImmutable::parse($repeat['ends_on'])->toDateString() : null,
            $end === 'after_count' ? (string) (int) $repeat['max_occurrences'] : null, $repeat['mode'] ?? null,
        ]);
    }

    public static function payment(?int $actor, Debt $debt, CarbonImmutable $paidOn, Money $amount, MoneyAccount $account, ?Money $accountAmount, ?string $note): string
    {
        return self::encode(['payment', (string) $actor, strtolower($debt->ulid), $paidOn->toDateString(),
            (string) $amount->getMinorAmount(), strtolower($account->ulid),
            (string) ($account->currency === $debt->currency ? $amount : ($accountAmount ?? $amount))->getMinorAmount(), trim($note ?? '')]);
    }

    public static function verify(Transaction|DebtPayment $record, string $fingerprint): void
    {
        if ($record->request_fingerprint !== null && $record->request_fingerprint !== $fingerprint) {
            throw new ReplayConflict('idempotency_conflict');
        }
        if ($record->request_fingerprint === null || $record->trashed()) {
            throw new ReplayConflict('reconciliation_required');
        }
    }

    public static function isKeyViolation(UniqueConstraintViolationException $exception, string $table): bool
    {
        $message = $exception->errorInfo[2] ?? '';

        return str_contains(explode("\n", $message, 2)[0], '"'.$table.'_workspace_id_client_request_id_unique"')
            || $message === "UNIQUE constraint failed: {$table}.workspace_id, {$table}.client_request_id";
    }
}
