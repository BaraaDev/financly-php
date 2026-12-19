<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;

class CurrencySeeder extends Seeder
{
    /**
     * ISO 4217 currencies offered by default, with their number of minor digits.
     */
    public function run(): void
    {
        $currencies = [
            ['EGP', 'جنيه مصري', 'Egyptian Pound', 2, 'ج.م', 'EGP'],
            ['USD', 'دولار أمريكي', 'US Dollar', 2, '$', 'USD'],
            ['EUR', 'يورو', 'Euro', 2, '€', 'EUR'],
            ['SAR', 'ريال سعودي', 'Saudi Riyal', 2, 'ر.س', 'SAR'],
            ['AED', 'درهم إماراتي', 'UAE Dirham', 2, 'د.إ', 'AED'],
            ['KWD', 'دينار كويتي', 'Kuwaiti Dinar', 3, 'د.ك', 'KWD'],
            ['QAR', 'ريال قطري', 'Qatari Riyal', 2, 'ر.ق', 'QAR'],
            ['BHD', 'دينار بحريني', 'Bahraini Dinar', 3, 'د.ب', 'BHD'],
            ['OMR', 'ريال عماني', 'Omani Rial', 3, 'ر.ع', 'OMR'],
            ['JOD', 'دينار أردني', 'Jordanian Dinar', 3, 'د.أ', 'JOD'],
            ['GBP', 'جنيه إسترليني', 'British Pound', 2, '£', 'GBP'],
            ['JPY', 'ين ياباني', 'Japanese Yen', 0, '¥', 'JPY'],
        ];

        foreach ($currencies as [$code, $nameAr, $nameEn, $minorUnit, $symbolAr, $symbolEn]) {
            Currency::updateOrCreate(['code' => $code], [
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
                'minor_unit' => $minorUnit,
                'symbol_ar' => $symbolAr,
                'symbol_en' => $symbolEn,
            ]);
        }
    }
}
