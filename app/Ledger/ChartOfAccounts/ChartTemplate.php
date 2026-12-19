<?php

namespace App\Ledger\ChartOfAccounts;

use App\Enums\LedgerAccountType;
use App\Enums\WorkspaceType;
use App\Models\LedgerAccount;
use App\Models\Workspace;

/**
 * Default charts of accounts per workspace type (research C9). System keys are what posting rules look up.
 */
class ChartTemplate
{
    /**
     * @return list<array{code: string, key: ?string, type: LedgerAccountType, ar: string, en: string, parent: ?string, postable: bool}>
     */
    public static function definitions(WorkspaceType $type): array
    {
        $asset = LedgerAccountType::Asset;
        $liability = LedgerAccountType::Liability;
        $equity = LedgerAccountType::Equity;
        $income = LedgerAccountType::Income;
        $expense = LedgerAccountType::Expense;

        $accounts = [
            ['1000', null, $asset, 'الأصول', 'Assets', null, false],
            ['1100', 'cash_and_banks', $asset, 'النقدية والبنوك', 'Cash and banks', '1000', false],
            ['1110', 'cash', $asset, 'النقدية', 'Cash', '1100', true],
            ['1120', 'bank', $asset, 'البنوك', 'Banks', '1100', true],
            ['1130', 'e_wallets', $asset, 'المحافظ الإلكترونية', 'E-wallets', '1100', false],
            ['1140', 'savings', $asset, 'الادخار', 'Savings', '1100', false],
            ['1200', 'receivables', $asset, 'مستحقات لي', 'Receivables', '1000', true],
            ['2000', null, $liability, 'الالتزامات', 'Liabilities', null, false],
            ['2100', 'payables', $liability, 'مستحقات عليّ وقروض', 'Payables and loans', '2000', true],
            ['2150', 'credit_cards', $liability, 'البطاقات الائتمانية', 'Credit cards', '2000', false],
            ['3000', null, $equity, 'حقوق الملكية', 'Equity', null, false],
            ['3100', 'opening_equity', $equity, 'الأرصدة الافتتاحية', 'Opening balances', '3000', true],
            ['4000', null, $income, 'الإيرادات', 'Income', null, false],
            ['4100', 'salary', $income, 'الراتب', 'Salary', '4000', true],
            ['4200', 'freelance', $income, 'العمل الحر', 'Freelance', '4000', true],
            ['4300', 'investment_income', $income, 'دخل الاستثمار', 'Investment income', '4000', true],
            ['4350', 'interest_income', $income, 'فوائد دائنة', 'Interest income', '4000', true],
            ['4900', 'other_income', $income, 'دخل آخر', 'Other income', '4000', true],
            ['5000', null, $expense, 'المصروفات', 'Expenses', null, false],
            ['5100', 'housing', $expense, 'السكن والفواتير', 'Housing and bills', '5000', true],
            ['5200', 'groceries', $expense, 'البقالة', 'Groceries', '5000', true],
            ['5300', 'restaurants', $expense, 'المطاعم', 'Restaurants', '5000', true],
            ['5400', 'transport', $expense, 'المواصلات', 'Transport', '5000', true],
            ['5500', 'education', $expense, 'التعليم', 'Education', '5000', true],
            ['5600', 'health', $expense, 'الصحة', 'Health', '5000', true],
            ['5800', 'interest_expense', $expense, 'فوائد مدينة', 'Interest expense', '5000', true],
            ['5850', 'bad_debts', $expense, 'ديون معدومة', 'Bad debts', '5000', true],
            ['5900', 'other_expenses', $expense, 'مصروفات أخرى', 'Other expenses', '5000', true],
            ['5950', 'fx_gain_loss', $expense, 'فروق العملة', 'Exchange differences', '5000', true],
        ];

        if ($type === WorkspaceType::Business) {
            $accounts = array_merge($accounts, [
                ['1300', 'inventory', $asset, 'المخزون', 'Inventory', '1000', true],
                ['1400', 'vat_recoverable', $asset, 'ضريبة قابلة للاسترداد', 'VAT recoverable', '1000', true],
                ['2200', 'vat_payable', $liability, 'ضريبة القيمة المضافة المستحقة', 'VAT payable', '2000', true],
                ['3200', 'retained_earnings', $equity, 'الأرباح المحتجزة', 'Retained earnings', '3000', true],
                ['4500', 'sales', $income, 'المبيعات', 'Sales revenue', '4000', true],
                ['4510', 'sales_returns', $income, 'مردودات المبيعات', 'Sales returns', '4000', true],
                ['5010', 'cogs', $expense, 'تكلفة البضاعة المباعة', 'Cost of goods sold', '5000', true],
                ['5020', 'operating_expenses', $expense, 'مصروفات تشغيلية', 'Operating expenses', '5000', true],
            ]);
        }

        return array_map(fn (array $row): array => [
            'code' => $row[0],
            'key' => $row[1],
            'type' => $row[2],
            'ar' => $row[3],
            'en' => $row[4],
            'parent' => $row[5],
            'postable' => $row[6],
        ], $accounts);
    }

    public static function apply(Workspace $workspace): void
    {
        $byCode = [];

        foreach (self::definitions($workspace->type) as $definition) {
            $byCode[$definition['code']] = LedgerAccount::query()->create([
                'workspace_id' => $workspace->id,
                'code' => $definition['code'],
                'name_ar' => $definition['ar'],
                'name_en' => $definition['en'],
                'type' => $definition['type'],
                'parent_id' => $definition['parent'] !== null ? $byCode[$definition['parent']]->id : null,
                'system_key' => $definition['key'],
                'is_postable' => $definition['postable'],
            ]);
        }
    }
}
