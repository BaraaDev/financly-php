<?php

namespace App\Support\Benchmark;

/**
 * The 33 tables that the PHP and Rust editions share (spec 008, data-model.md "Domain tables").
 *
 * Framework-owned tables (sessions, cache, cache_locks, jobs, job_batches, failed_jobs, migrations)
 * differ between the editions and are not listed.
 */
final class DomainTables
{
    /**
     * @var list<string>
     */
    public const NAMES = [
        'attachments',
        'audit_records',
        'categories',
        'currencies',
        'debt_follow_ups',
        'debt_installments',
        'debt_payment_allocations',
        'debt_payments',
        'debts',
        'exchange_rate_fetches',
        'exchange_rates',
        'financial_periods',
        'journal_entries',
        'journal_lines',
        'ledger_accounts',
        'membership_permission_denials',
        'memberships',
        'model_has_permissions',
        'model_has_roles',
        'money_accounts',
        'parties',
        'passkeys',
        'password_reset_tokens',
        'permissions',
        'personal_access_tokens',
        'recurring_occurrences',
        'recurring_rules',
        'role_has_permissions',
        'roles',
        'transactions',
        'users',
        'workspace_sequences',
        'workspaces',
    ];
}
