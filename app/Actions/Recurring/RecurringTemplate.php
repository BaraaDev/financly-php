<?php

namespace App\Actions\Recurring;

use App\Actions\Transactions\TransactionData;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\RecurringRule;
use Carbon\CarbonImmutable;

/**
 * Converts between a recurring rule's stored template and transaction input.
 */
class RecurringTemplate
{
    /**
     * @return array{kind: string, amount: string, money_account: string, category: ?string, party: ?string, description: ?string, note: ?string}
     */
    public static function from(TransactionData $data): array
    {
        return [
            'kind' => $data->kind->value,
            'amount' => (string) $data->amount->getAmount(),
            'money_account' => $data->moneyAccount->ulid,
            'category' => $data->category?->ulid,
            'party' => $data->party?->ulid,
            'description' => $data->description,
            'note' => $data->note,
        ];
    }

    public static function dataFor(RecurringRule $rule, CarbonImmutable $on): TransactionData
    {
        return TransactionData::fromInput([...$rule->template, 'occurred_on' => $on->toDateString()]);
    }

    /**
     * Why the rule cannot run right now: its account or category was archived or removed (FR-024).
     */
    public static function blockingReason(RecurringRule $rule): ?string
    {
        $account = MoneyAccount::query()->withoutGlobalScope('workspace')->where('ulid', $rule->template['money_account'] ?? '')->first();

        if ($account === null || $account->isArchived()) {
            return 'account_archived';
        }

        $category = Category::query()->withoutGlobalScope('workspace')->where('ulid', $rule->template['category'] ?? '')->first();

        if ($category === null || $category->isArchived()) {
            return 'category_archived';
        }

        return null;
    }
}
