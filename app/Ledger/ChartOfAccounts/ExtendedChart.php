<?php

namespace App\Ledger\ChartOfAccounts;

use App\Enums\LedgerAccountType;
use App\Enums\WorkspaceType;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The extended business chart: ready-made groups and accounts a business adds on top of its default chart
 * (fixed assets, provisions, taxes, capital, payroll, selling and administrative expenses).
 * These accounts carry no system key: no posting rule looks them up, and an unused one can be deleted.
 * An account is recognised by its code, so installing again only adds what is missing.
 */
class ExtendedChart
{
    /**
     * Parents come before their children; a parent is either in this list or in the default business chart.
     *
     * @return list<array{code: string, type: LedgerAccountType, ar: string, en: string, parent: string, postable: bool}>
     */
    public static function definitions(): array
    {
        $asset = LedgerAccountType::Asset;
        $liability = LedgerAccountType::Liability;
        $equity = LedgerAccountType::Equity;
        $income = LedgerAccountType::Income;
        $expense = LedgerAccountType::Expense;

        $accounts = [
            ['1150', $asset, 'شيكات تحت التحصيل', 'Cheques under collection', '1100', true],
            ['1160', $asset, 'عهد وسلف نقدية', 'Petty cash floats', '1100', true],
            ['1250', $asset, 'أرصدة مدينة أخرى', 'Other receivables', '1000', false],
            ['1251', $asset, 'مصروفات مدفوعة مقدمًا', 'Prepaid expenses', '1250', true],
            ['1252', $asset, 'سلف العاملين', 'Employee advances', '1250', true],
            ['1253', $asset, 'تأمينات لدى الغير', 'Deposits with others', '1250', true],
            ['1254', $asset, 'إيرادات مستحقة', 'Accrued income', '1250', true],
            ['1255', $asset, 'أوراق قبض', 'Notes receivable', '1250', true],
            ['1256', $asset, 'دفعات مقدمة للموردين', 'Advances to suppliers', '1250', true],
            ['1257', $asset, 'ضريبة خصم من المنبع مدينة', 'Withholding tax receivable', '1250', true],
            ['1350', $asset, 'مخزون الإنتاج والمستلزمات', 'Production and supplies inventory', '1000', false],
            ['1351', $asset, 'خامات', 'Raw materials', '1350', true],
            ['1352', $asset, 'إنتاج تحت التشغيل', 'Work in progress', '1350', true],
            ['1353', $asset, 'إنتاج تام', 'Finished goods', '1350', true],
            ['1354', $asset, 'قطع غيار ومهمات', 'Spare parts and supplies', '1350', true],
            ['1355', $asset, 'بضاعة بالطريق', 'Goods in transit', '1350', true],
            ['1500', $asset, 'الأصول الثابتة', 'Fixed assets', '1000', false],
            ['1510', $asset, 'أراضي', 'Land', '1500', true],
            ['1520', $asset, 'مباني وإنشاءات', 'Buildings', '1500', true],
            ['1530', $asset, 'آلات ومعدات', 'Machinery and equipment', '1500', true],
            ['1540', $asset, 'وسائل نقل وانتقال', 'Vehicles', '1500', true],
            ['1550', $asset, 'أثاث وتجهيزات', 'Furniture and fixtures', '1500', true],
            ['1560', $asset, 'أجهزة حاسب آلي', 'Computers', '1500', true],
            ['1570', $asset, 'عدد وأدوات', 'Tools', '1500', true],
            ['1580', $asset, 'مشروعات تحت التنفيذ', 'Projects in progress', '1500', true],
            ['1600', $asset, 'مجمع الإهلاك', 'Accumulated depreciation', '1000', false],
            ['1620', $asset, 'مجمع إهلاك المباني', 'Accumulated depreciation: buildings', '1600', true],
            ['1630', $asset, 'مجمع إهلاك الآلات والمعدات', 'Accumulated depreciation: machinery and equipment', '1600', true],
            ['1640', $asset, 'مجمع إهلاك وسائل النقل', 'Accumulated depreciation: vehicles', '1600', true],
            ['1650', $asset, 'مجمع إهلاك الأثاث والتجهيزات', 'Accumulated depreciation: furniture and fixtures', '1600', true],
            ['1660', $asset, 'مجمع إهلاك أجهزة الحاسب', 'Accumulated depreciation: computers', '1600', true],
            ['1670', $asset, 'مجمع إهلاك العدد والأدوات', 'Accumulated depreciation: tools', '1600', true],
            ['1700', $asset, 'أصول غير ملموسة', 'Intangible assets', '1000', false],
            ['1710', $asset, 'شهرة المحل', 'Goodwill', '1700', true],
            ['1720', $asset, 'برامج وتراخيص', 'Software and licences', '1700', true],
            ['1730', $asset, 'علامات تجارية وبراءات اختراع', 'Trademarks and patents', '1700', true],
            ['1740', $asset, 'مصروفات التأسيس', 'Formation costs', '1700', true],
            ['1800', $asset, 'استثمارات طويلة الأجل', 'Long-term investments', '1000', false],
            ['1810', $asset, 'استثمارات في شركات', 'Investments in companies', '1800', true],
            ['1820', $asset, 'ودائع طويلة الأجل', 'Long-term deposits', '1800', true],

            ['2300', $liability, 'أرصدة دائنة أخرى', 'Other payables', '2000', false],
            ['2310', $liability, 'مصروفات مستحقة', 'Accrued expenses', '2300', true],
            ['2320', $liability, 'رواتب وأجور مستحقة', 'Accrued salaries and wages', '2300', true],
            ['2330', $liability, 'إيرادات مقدمة', 'Deferred income', '2300', true],
            ['2340', $liability, 'دفعات مقدمة من العملاء', 'Customer advances', '2300', true],
            ['2350', $liability, 'أوراق دفع', 'Notes payable', '2300', true],
            ['2360', $liability, 'تأمينات للغير', 'Deposits from others', '2300', true],
            ['2370', $liability, 'توزيعات أرباح مستحقة', 'Dividends payable', '2300', true],
            ['2400', $liability, 'ضرائب وتأمينات مستحقة', 'Taxes and social insurance payable', '2000', false],
            ['2410', $liability, 'ضريبة كسب العمل', 'Payroll tax payable', '2400', true],
            ['2420', $liability, 'ضريبة الخصم والتحصيل', 'Withholding tax payable', '2400', true],
            ['2430', $liability, 'ضريبة الدخل المستحقة', 'Income tax payable', '2400', true],
            ['2440', $liability, 'التأمينات الاجتماعية', 'Social insurance payable', '2400', true],
            ['2450', $liability, 'دمغات ورسوم مستحقة', 'Stamp duties and fees payable', '2400', true],
            ['2500', $liability, 'المخصصات', 'Provisions', '2000', false],
            ['2510', $liability, 'مخصص ديون مشكوك في تحصيلها', 'Provision for doubtful debts', '2500', true],
            ['2520', $liability, 'مخصص مكافأة نهاية الخدمة', 'Provision for end-of-service benefits', '2500', true],
            ['2530', $liability, 'مخصص ضرائب', 'Provision for taxes', '2500', true],
            ['2540', $liability, 'مخصص مطالبات', 'Provision for claims', '2500', true],
            ['2600', $liability, 'قروض وتسهيلات قصيرة الأجل', 'Short-term loans and facilities', '2000', false],
            ['2610', $liability, 'بنوك سحب على المكشوف', 'Bank overdrafts', '2600', true],
            ['2620', $liability, 'قروض قصيرة الأجل', 'Short-term loans', '2600', true],
            ['2630', $liability, 'أقساط تستحق خلال العام', 'Current portion of long-term loans', '2600', true],
            ['2700', $liability, 'التزامات طويلة الأجل', 'Long-term liabilities', '2000', false],
            ['2710', $liability, 'قروض طويلة الأجل', 'Long-term loans', '2700', true],
            ['2720', $liability, 'قروض الشركاء', 'Partner loans', '2700', true],
            ['2730', $liability, 'التزامات تأجير تمويلي', 'Finance lease liabilities', '2700', true],

            ['3300', $equity, 'رأس المال والشركاء', 'Capital and partners', '3000', false],
            ['3310', $equity, 'رأس المال', 'Capital', '3300', true],
            ['3320', $equity, 'جاري الشركاء', 'Partners\' current accounts', '3300', true],
            ['3330', $equity, 'المسحوبات الشخصية', 'Drawings', '3300', true],
            ['3400', $equity, 'الاحتياطيات', 'Reserves', '3000', false],
            ['3410', $equity, 'احتياطي قانوني', 'Legal reserve', '3400', true],
            ['3420', $equity, 'احتياطي عام', 'General reserve', '3400', true],
            ['3500', $equity, 'أرباح وخسائر العام', 'Profit or loss for the year', '3000', true],

            ['4520', $income, 'خصم مسموح به', 'Sales discounts', '4000', true],
            ['4600', $income, 'إيرادات الخدمات', 'Service revenue', '4000', false],
            ['4610', $income, 'إيرادات خدمات', 'Services rendered', '4600', true],
            ['4620', $income, 'إيرادات صيانة وتركيبات', 'Maintenance and installation', '4600', true],
            ['4630', $income, 'إيرادات عقود ومقاولات', 'Contract revenue', '4600', true],
            ['4640', $income, 'عمولات دائنة', 'Commission income', '4600', true],
            ['4700', $income, 'إيرادات متنوعة', 'Miscellaneous income', '4000', false],
            ['4710', $income, 'إيرادات إيجارات', 'Rental income', '4700', true],
            ['4720', $income, 'أرباح بيع أصول ثابتة', 'Gain on sale of fixed assets', '4700', true],
            ['4730', $income, 'خصم مكتسب', 'Purchase discounts earned', '4700', true],
            ['4740', $income, 'تعويضات وغرامات محصلة', 'Compensation and penalties received', '4700', true],
            ['4750', $income, 'إيرادات سنوات سابقة', 'Prior-year income', '4700', true],
            ['4760', $income, 'منح وإعانات', 'Grants and subsidies', '4700', true],

            ['5030', $expense, 'المشتريات وتكاليف النشاط', 'Purchases and direct costs', '5000', false],
            ['5031', $expense, 'المشتريات', 'Purchases', '5030', true],
            ['5032', $expense, 'مردودات المشتريات', 'Purchase returns', '5030', true],
            ['5033', $expense, 'مصاريف نقل المشتريات', 'Freight inward', '5030', true],
            ['5034', $expense, 'رسوم جمركية وتخليص', 'Customs and clearance', '5030', true],
            ['5035', $expense, 'أجور مباشرة', 'Direct labour', '5030', true],
            ['5036', $expense, 'خامات ومستلزمات تشغيل', 'Materials and consumables', '5030', true],
            ['5037', $expense, 'مقاولو الباطن', 'Subcontractors', '5030', true],
            ['5038', $expense, 'صيانة تشغيلية', 'Production maintenance', '5030', true],
            ['5060', $expense, 'مصروفات البيع والتسويق', 'Selling and marketing expenses', '5000', false],
            ['5061', $expense, 'دعاية وإعلان', 'Advertising', '5060', true],
            ['5062', $expense, 'عمولات مبيعات', 'Sales commissions', '5060', true],
            ['5063', $expense, 'شحن وتوصيل للعملاء', 'Delivery to customers', '5060', true],
            ['5064', $expense, 'تعبئة وتغليف', 'Packaging', '5060', true],
            ['5065', $expense, 'معارض ومؤتمرات', 'Exhibitions and events', '5060', true],
            ['5066', $expense, 'عينات وهدايا', 'Samples and gifts', '5060', true],
            ['5067', $expense, 'تسويق إلكتروني', 'Online marketing', '5060', true],
            ['5070', $expense, 'الرواتب والأجور', 'Salaries and wages', '5000', false],
            ['5071', $expense, 'رواتب أساسية', 'Basic salaries', '5070', true],
            ['5072', $expense, 'بدلات', 'Allowances', '5070', true],
            ['5073', $expense, 'حوافز ومكافآت', 'Incentives and bonuses', '5070', true],
            ['5074', $expense, 'أجر إضافي', 'Overtime', '5070', true],
            ['5075', $expense, 'حصة المنشأة في التأمينات الاجتماعية', 'Employer social insurance', '5070', true],
            ['5076', $expense, 'تأمين طبي', 'Medical insurance', '5070', true],
            ['5077', $expense, 'مكافأة نهاية الخدمة', 'End-of-service benefits', '5070', true],
            ['5078', $expense, 'تدريب وتطوير', 'Training', '5070', true],
            ['5079', $expense, 'عمالة مؤقتة', 'Temporary labour', '5070', true],
            ['5080', $expense, 'الإهلاك والاستهلاك', 'Depreciation and amortisation', '5000', false],
            ['5082', $expense, 'إهلاك المباني', 'Depreciation: buildings', '5080', true],
            ['5083', $expense, 'إهلاك الآلات والمعدات', 'Depreciation: machinery and equipment', '5080', true],
            ['5084', $expense, 'إهلاك وسائل النقل', 'Depreciation: vehicles', '5080', true],
            ['5085', $expense, 'إهلاك الأثاث والتجهيزات', 'Depreciation: furniture and fixtures', '5080', true],
            ['5086', $expense, 'إهلاك أجهزة الحاسب', 'Depreciation: computers', '5080', true],
            ['5087', $expense, 'إهلاك العدد والأدوات', 'Depreciation: tools', '5080', true],
            ['5088', $expense, 'استهلاك الأصول غير الملموسة', 'Amortisation of intangible assets', '5080', true],
            ['5090', $expense, 'ضرائب ومخصصات وخسائر', 'Taxes, provisions and losses', '5000', false],
            ['5091', $expense, 'ضريبة الدخل', 'Income tax', '5090', true],
            ['5092', $expense, 'ضرائب عقارية ورسوم', 'Property taxes and duties', '5090', true],
            ['5093', $expense, 'دمغات', 'Stamp duties', '5090', true],
            ['5094', $expense, 'مخصصات مكوّنة', 'Provisions charged', '5090', true],
            ['5095', $expense, 'خسائر بيع أصول ثابتة', 'Loss on sale of fixed assets', '5090', true],
            ['5096', $expense, 'مصروفات سنوات سابقة', 'Prior-year expenses', '5090', true],
            ['5700', $expense, 'المصروفات العمومية والإدارية', 'General and administrative expenses', '5000', false],
            ['5701', $expense, 'إيجارات', 'Rent', '5700', true],
            ['5702', $expense, 'كهرباء', 'Electricity', '5700', true],
            ['5703', $expense, 'مياه وغاز', 'Water and gas', '5700', true],
            ['5704', $expense, 'تليفون وإنترنت', 'Phone and internet', '5700', true],
            ['5705', $expense, 'أدوات مكتبية ومطبوعات', 'Stationery and printing', '5700', true],
            ['5706', $expense, 'صيانة وإصلاحات', 'Maintenance and repairs', '5700', true],
            ['5707', $expense, 'نظافة وضيافة', 'Cleaning and hospitality', '5700', true],
            ['5708', $expense, 'أتعاب مهنية واستشارات', 'Professional and consulting fees', '5700', true],
            ['5709', $expense, 'أتعاب مراجعة ومحاسبة', 'Audit and accounting fees', '5700', true],
            ['5710', $expense, 'رسوم حكومية وتراخيص', 'Government fees and licences', '5700', true],
            ['5711', $expense, 'اشتراكات وبرامج', 'Subscriptions and software', '5700', true],
            ['5712', $expense, 'تأمين', 'Insurance', '5700', true],
            ['5713', $expense, 'أمن وحراسة', 'Security', '5700', true],
            ['5714', $expense, 'مصروفات بنكية', 'Bank charges', '5700', true],
            ['5715', $expense, 'سفر وانتقالات', 'Travel', '5700', true],
            ['5716', $expense, 'وقود وزيوت', 'Fuel', '5700', true],
            ['5717', $expense, 'بريد وشحن', 'Postage and courier', '5700', true],
            ['5718', $expense, 'تبرعات', 'Donations', '5700', true],
            ['5719', $expense, 'غرامات وجزاءات', 'Fines and penalties', '5700', true],
            ['5720', $expense, 'مصروفات متنوعة', 'Sundry expenses', '5700', true],
        ];

        return array_map(fn (array $row): array => [
            'code' => $row[0],
            'type' => $row[1],
            'ar' => $row[2],
            'en' => $row[3],
            'parent' => $row[4],
            'postable' => $row[5],
        ], $accounts);
    }

    /**
     * How many accounts installing would add to this workspace.
     */
    public static function missing(Workspace $workspace): int
    {
        return count(self::pending($workspace));
    }

    /**
     * Add the accounts the workspace does not have yet, and say how many were added.
     */
    public static function install(Workspace $workspace): int
    {
        return DB::transaction(function () use ($workspace): int {
            $pending = self::pending($workspace);
            $ids = self::accounts($workspace)->pluck('id', 'code')->all();

            foreach ($pending as $definition) {
                $ids[$definition['code']] = LedgerAccount::query()->create([
                    'workspace_id' => $workspace->id,
                    'code' => $definition['code'],
                    'name_ar' => $definition['ar'],
                    'name_en' => $definition['en'],
                    'type' => $definition['type'],
                    'parent_id' => $ids[$definition['parent']],
                    'is_postable' => $definition['postable'],
                ])->id;
            }

            return count($pending);
        });
    }

    /**
     * The definitions to add: a code the workspace already uses is left alone, and so is anything whose
     * parent is missing or takes entries itself (a code the business gave to an account of its own).
     *
     * @return list<array{code: string, type: LedgerAccountType, ar: string, en: string, parent: string, postable: bool}>
     */
    private static function pending(Workspace $workspace): array
    {
        if ($workspace->type !== WorkspaceType::Business) {
            return [];
        }

        $postableByCode = self::accounts($workspace)->pluck('is_postable', 'code')->all();
        $pending = [];

        foreach (self::definitions() as $definition) {
            $isTaken = array_key_exists($definition['code'], $postableByCode);
            $parentIsGroup = ($postableByCode[$definition['parent']] ?? null) === false;

            if ($isTaken || ! $parentIsGroup) {
                continue;
            }

            $postableByCode[$definition['code']] = $definition['postable'];
            $pending[] = $definition;
        }

        return $pending;
    }

    /**
     * @return Collection<int, LedgerAccount>
     */
    private static function accounts(Workspace $workspace): Collection
    {
        return LedgerAccount::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->get(['id', 'code', 'is_postable']);
    }
}
