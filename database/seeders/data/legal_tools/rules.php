<?php

/*
| Calculator rules (LegalToolsSeeder). `seed_status`:
|  - auto:      published on a local machine (demo), under_review elsewhere until a legal reviewer
|               approves it in Admin → Legal Tools → Rules.
|  - published: measurement standards (not law), published everywhere.
|  - draft:     a TEMPLATE without amounts. Court fees and transfer charges change with each Finance
|               Act and provincial notification; an admin must enter the current figures and source
|               before publishing. Until then the calculators say "manual verification required".
| Codes group versions of the same rule across amendments (kind + jurisdiction + code is unique here).
*/
$limitation = fn (string $code, string $name, string $nameUr, int $period, string $unit, string $startsFrom, string $startsFromUr, string $provision, string $category, bool $condonable = false, string $jurisdiction = 'federal') => [
    'kind' => 'limitation', 'jurisdiction' => $jurisdiction, 'code' => $code, 'name' => $name, 'name_ur' => $nameUr, 'category' => $category,
    'config' => ['period' => $period, 'unit' => $unit, 'starts_from' => $startsFrom, 'starts_from_ur' => $startsFromUr, 'condonable' => $condonable],
    'legal_provision' => $provision, 'source_reference' => 'Limitation Act, 1908 (First Schedule) and the statute named', 'source_url' => 'https://pakistancode.gov.pk',
    'seed_status' => 'auto',
];

$courtFee = function (string $jurisdiction, string $category, string $courtType, string $name, string $type, string $schedule): array {
    $config = match ($type) {
        'slabs' => ['type' => 'slabs', 'slabs' => [['from' => 0, 'to' => null, 'base' => null, 'rate' => null, 'per' => null, 'per_amount' => null]], 'min' => null, 'max' => null, 'rounding' => 'ceil', 'exemptions' => []],
        'fixed' => ['type' => 'fixed', 'amount' => null, 'exemptions' => []],
        default => ['type' => 'percentage', 'rate' => null, 'min' => null, 'max' => null, 'rounding' => 'ceil', 'exemptions' => []],
    };

    return [
        'kind' => 'court_fee', 'jurisdiction' => $jurisdiction, 'code' => "{$category}-{$courtType}", 'name' => $name, 'category' => $category, 'court_type' => $courtType,
        'config' => $config, 'legal_provision' => 'Court Fees Act, 1870, s. 7', 'schedule_reference' => $schedule,
        'notes' => 'Template: enter the rate, slabs and any cap from the schedule in force in this province, with the amending Finance Act or notification as the source, then send for review.',
        'seed_status' => 'draft',
    ];
};

$transfer = fn (string $jurisdiction, string $code, string $name, string $nameUr, string $provision, string $payer, array $extra = []) => [
    'kind' => 'property_transfer', 'jurisdiction' => $jurisdiction, 'code' => $code, 'name' => $name, 'name_ur' => $nameUr, 'category' => $code,
    'config' => ['type' => 'percentage', 'rate' => null, 'filer_rate' => null, 'non_filer_rate' => null, 'value_basis' => 'higher', 'payer' => $payer, 'property_types' => [], 'area_types' => [], 'min' => null, 'max' => null, 'rounding' => 'nearest'] + $extra,
    'legal_provision' => $provision,
    'notes' => 'Template: enter the current rate(s) from the Finance Act / notification in force, the property and area types it applies to, and the source, then send for review.',
    'seed_status' => 'draft',
];

$provinces = ['punjab' => 'Punjab', 'sindh' => 'Sindh', 'kp' => 'Khyber Pakhtunkhwa', 'balochistan' => 'Balochistan', 'ict' => 'Islamabad'];

$rules = [
    // Land measurement standards (not law: the measure written in the title documents decides).
    ['kind' => 'land_standard', 'jurisdiction' => 'federal', 'code' => 'marla-272', 'name' => 'Revenue Marla (272.25 sq ft)', 'name_ur' => 'ریونیو مرلہ (272.25 مربع فٹ)', 'config' => ['marla_sqft' => 272.25, 'kanal_marla' => 20], 'notes' => 'Traditional revenue measure: 1 Kanal = 20 Marla = 5,445 sq ft; 8 Kanal = 1 acre.', 'sort_order' => 1, 'seed_status' => 'published'],
    ['kind' => 'land_standard', 'jurisdiction' => 'federal', 'code' => 'marla-225', 'name' => 'Society / urban Marla (225 sq ft)', 'name_ur' => 'سوسائٹی / شہری مرلہ (225 مربع فٹ)', 'config' => ['marla_sqft' => 225, 'kanal_marla' => 20], 'notes' => 'Used by many housing societies and development authorities: 1 Kanal = 4,500 sq ft. Check the scheme bylaws.', 'sort_order' => 2, 'seed_status' => 'published'],
    ['kind' => 'land_standard', 'jurisdiction' => 'federal', 'code' => 'marla-250', 'name' => '250 sq ft Marla', 'name_ur' => '250 مربع فٹ مرلہ', 'config' => ['marla_sqft' => 250, 'kanal_marla' => 20], 'notes' => 'Reported in some schemes and areas. Confirm the local practice before publishing.', 'sort_order' => 3, 'seed_status' => 'draft'],

    // Limitation periods (First Schedule, Limitation Act 1908, and special statutes).
    $limitation('art-57', 'Suit for money lent (Art. 57)', 'قرض کی رقم کی وصولی کا دعویٰ (آرٹیکل 57)', 3, 'years', 'When the loan is made', 'جب قرض دیا گیا', 'Limitation Act 1908, Art. 57', 'suit'),
    $limitation('art-91', 'Suit to cancel or set aside an instrument (Art. 91)', 'دستاویز کی منسوخی کا دعویٰ (آرٹیکل 91)', 3, 'years', 'When the facts entitling the plaintiff to have it cancelled first become known to him', 'جب منسوخی کے حق دینے والے حقائق مدعی کے علم میں آئیں', 'Limitation Act 1908, Art. 91', 'suit'),
    $limitation('art-103', 'Suit for prompt dower (Art. 103)', 'مہر معجل کا دعویٰ (آرٹیکل 103)', 3, 'years', 'When the dower is demanded and refused, or the marriage is dissolved by death or divorce', 'جب مہر طلب کرنے پر انکار ہو، یا موت یا طلاق سے نکاح ختم ہو', 'Limitation Act 1908, Art. 103', 'family'),
    $limitation('art-104', 'Suit for deferred dower (Art. 104)', 'مہر مؤجل کا دعویٰ (آرٹیکل 104)', 3, 'years', 'When the marriage is dissolved by death or divorce', 'جب موت یا طلاق سے نکاح ختم ہو', 'Limitation Act 1908, Art. 104', 'family'),
    $limitation('art-113', 'Suit for specific performance of a contract (Art. 113)', 'تعمیلِ معاہدہ کا دعویٰ (آرٹیکل 113)', 3, 'years', 'The date fixed for performance or, if none, when the plaintiff has notice that performance is refused', 'تعمیل کی مقررہ تاریخ، یا تاریخ نہ ہو تو جب مدعی کو انکار کا علم ہو', 'Limitation Act 1908, Art. 113', 'suit'),
    $limitation('art-115', 'Compensation for breach of an unregistered contract (Art. 115)', 'غیر رجسٹرڈ معاہدے کی خلاف ورزی پر ہرجانہ (آرٹیکل 115)', 3, 'years', 'When the contract is broken', 'جب معاہدے کی خلاف ورزی ہو', 'Limitation Act 1908, Art. 115', 'suit'),
    $limitation('art-116', 'Compensation for breach of a registered contract (Art. 116)', 'رجسٹرڈ معاہدے کی خلاف ورزی پر ہرجانہ (آرٹیکل 116)', 6, 'years', 'When the period of limitation would begin to run against a suit brought on a similar unregistered contract', 'جب اسی طرح کے غیر رجسٹرڈ معاہدے پر میعاد شروع ہوتی', 'Limitation Act 1908, Art. 116', 'suit'),
    $limitation('art-120', 'Suit for which no period is provided elsewhere, incl. declaration (Art. 120)', 'وہ دعویٰ جس کی مدت کہیں اور مقرر نہ ہو، بشمول استقراری (آرٹیکل 120)', 6, 'years', 'When the right to sue accrues', 'جب دعویٰ کا حق پیدا ہو', 'Limitation Act 1908, Art. 120', 'suit'),
    $limitation('art-142', 'Possession of immovable property after dispossession (Art. 142)', 'بے دخلی کے بعد غیر منقولہ جائیداد کا قبضہ (آرٹیکل 142)', 12, 'years', 'The date of dispossession or discontinuance', 'بے دخلی کی تاریخ', 'Limitation Act 1908, Art. 142', 'suit'),
    $limitation('art-144', 'Possession of immovable property not otherwise provided for (Art. 144)', 'غیر منقولہ جائیداد کا قبضہ جس کی مدت مقرر نہ ہو (آرٹیکل 144)', 12, 'years', 'When the possession of the defendant becomes adverse to the plaintiff', 'جب مدعا علیہ کا قبضہ مدعی کے خلاف مخالفانہ ہو', 'Limitation Act 1908, Art. 144', 'suit'),
    $limitation('art-152', 'Appeal under the CPC to a court other than the High Court (Art. 152)', 'ہائی کورٹ کے علاوہ عدالت میں دیوانی اپیل (آرٹیکل 152)', 30, 'days', 'The date of the decree or order appealed from', 'ڈگری یا حکم کی تاریخ', 'Limitation Act 1908, Art. 152', 'appeal', true),
    $limitation('art-156', 'Appeal under the CPC to the High Court (Art. 156)', 'ہائی کورٹ میں دیوانی اپیل (آرٹیکل 156)', 90, 'days', 'The date of the decree or order appealed from', 'ڈگری یا حکم کی تاریخ', 'Limitation Act 1908, Art. 156', 'appeal', true),
    $limitation('art-163', 'Restoration of a suit dismissed for default (Art. 163)', 'عدم پیروی پر خارج دعویٰ کی بحالی (آرٹیکل 163)', 30, 'days', 'The date of the dismissal', 'اخراج کی تاریخ', 'Limitation Act 1908, Art. 163', 'application', true),
    $limitation('art-164', 'Setting aside an ex parte decree (Art. 164)', 'یکطرفہ ڈگری کی منسوخی (آرٹیکل 164)', 30, 'days', 'The date of the decree or, where the summons was not duly served, when the applicant had knowledge of the decree', 'ڈگری کی تاریخ، یا سمن کی درست تعمیل نہ ہو تو ڈگری کے علم کی تاریخ', 'Limitation Act 1908, Art. 164', 'application', true),
    $limitation('art-173', 'Review of judgment (Art. 173)', 'نظرِ ثانی (آرٹیکل 173)', 90, 'days', 'The date of the decree or order', 'ڈگری یا حکم کی تاریخ', 'Limitation Act 1908, Art. 173', 'review', true),
    $limitation('art-181', 'Application for which no period is provided (Art. 181)', 'وہ درخواست جس کی مدت مقرر نہ ہو (آرٹیکل 181)', 3, 'years', 'When the right to apply accrues', 'جب درخواست کا حق پیدا ہو', 'Limitation Act 1908, Art. 181', 'application'),
    $limitation('cpc-115', 'Civil revision in the High Court (CPC s. 115)', 'ہائی کورٹ میں دیوانی نگرانی (دفعہ 115)', 90, 'days', 'The date of the decision of the subordinate court', 'ماتحت عدالت کے فیصلے کی تاریخ', 'Code of Civil Procedure 1908, s. 115(1) proviso', 'revision', true),
    $limitation('fca-14', 'Family Court appeal (Family Courts Act s. 14)', 'فیملی کورٹ کے فیصلے کے خلاف اپیل (دفعہ 14)', 30, 'days', 'The date of the decree or decision', 'ڈگری یا فیصلے کی تاریخ', 'Family Courts Act 1964, s. 14', 'appeal', true),
    $limitation('crpc-417-2a', 'Appeal against acquittal by the complainant / aggrieved person (CrPC s. 417(2A))', 'متاثرہ شخص کی جانب سے بریت کے خلاف اپیل (دفعہ 417(2A))', 30, 'days', 'The date of the order of acquittal', 'بریت کے حکم کی تاریخ', 'Code of Criminal Procedure 1898, s. 417(2A)', 'appeal', true),
    $limitation('pb-preemption-30', 'Suit for pre-emption (Punjab Pre-emption Act s. 30)', 'شفعہ کا دعویٰ (پنجاب شفعہ ایکٹ دفعہ 30)', 4, 'months', 'Registration of the sale deed, attestation of the mutation, or the date the buyer takes physical possession, as the section provides', 'بیع نامے کی رجسٹریشن، انتقال کی تصدیق یا قبضہ، جیسا دفعہ میں ہے', 'Punjab Pre-emption Act 1991, s. 30', 'suit', false, 'punjab'),

    // Notice periods.
    ['kind' => 'notice_period', 'jurisdiction' => 'federal', 'code' => 'cpc-80', 'name' => 'Notice to Government / public officer before suit (CPC s. 80)', 'name_ur' => 'دعویٰ سے قبل حکومت / سرکاری افسر کو نوٹس (دفعہ 80)', 'config' => ['period' => 2, 'unit' => 'months', 'basis' => 'No suit lies until two months after written notice is delivered to the Government or left at the office of the public officer.'], 'legal_provision' => 'Code of Civil Procedure 1908, s. 80', 'seed_status' => 'auto'],
    ['kind' => 'notice_period', 'jurisdiction' => 'federal', 'code' => 'tpa-106-monthly', 'name' => 'Notice to quit, monthly tenancy (TPA s. 106)', 'name_ur' => 'ماہانہ کرایہ داری ختم کرنے کا نوٹس (دفعہ 106)', 'config' => ['period' => 15, 'unit' => 'days', 'basis' => 'Absent a contract or local law, a lease other than for agriculture or manufacture is month to month, terminable by fifteen days\' notice expiring with the end of a month of the tenancy. Provincial rent laws may displace this.'], 'legal_provision' => 'Transfer of Property Act 1882, s. 106', 'seed_status' => 'auto'],
    ['kind' => 'notice_period', 'jurisdiction' => 'federal', 'code' => 'tpa-106-yearly', 'name' => 'Notice to quit, agricultural / manufacturing lease (TPA s. 106)', 'name_ur' => 'زرعی / صنعتی پٹہ ختم کرنے کا نوٹس (دفعہ 106)', 'config' => ['period' => 6, 'unit' => 'months', 'basis' => 'A lease for agricultural or manufacturing purposes is from year to year, terminable by six months\' notice expiring with the end of a year of the tenancy.'], 'legal_provision' => 'Transfer of Property Act 1882, s. 106', 'seed_status' => 'auto'],
    ['kind' => 'notice_period', 'jurisdiction' => 'federal', 'code' => 'mflo-7', 'name' => 'Talaq becomes effective (MFLO s. 7)', 'name_ur' => 'طلاق کا مؤثر ہونا (دفعہ 7)', 'config' => ['period' => 90, 'unit' => 'days', 'basis' => 'Talaq is effective ninety days after notice is delivered to the Union Council Chairman (or at the end of pregnancy, if later), unless revoked.'], 'legal_provision' => 'Muslim Family Laws Ordinance 1961, s. 7(3)', 'seed_status' => 'auto'],

    // Property transfer charges: federal withholding taxes (templates).
    $transfer('federal', 'wht-236k', 'Advance tax on purchase (s. 236K)', 'خریداری پر ایڈوانس ٹیکس (236K)', 'Income Tax Ordinance 2001, s. 236K', 'buyer'),
    $transfer('federal', 'wht-236c', 'Advance tax on sale / transfer (s. 236C)', 'فروخت پر ایڈوانس ٹیکس (236C)', 'Income Tax Ordinance 2001, s. 236C', 'seller'),
];

foreach ($provinces as $code => $label) {
    $rules[] = $transfer($code, 'stamp-duty', "Stamp duty on conveyance ({$label})", 'اسٹامپ ڈیوٹی', 'Stamp Act 1899 (as amended by the province), Schedule I, conveyance', 'buyer');
    $rules[] = $transfer($code, 'registration-fee', "Registration fee ({$label})", 'رجسٹریشن فیس', 'Registration Act 1908 / provincial table of fees', 'buyer');
    $rules[] = $courtFee($code, 'civil_suit', 'civil_court', "Plaint in a suit for money or property ({$label})", 'slabs', 'Court Fees Act 1870, Schedule I, Art. 1 (as amended)');
    $rules[] = $courtFee($code, 'appeal', 'district_court', "Memorandum of appeal ({$label})", 'slabs', 'Court Fees Act 1870, Schedule I, Art. 1 (as amended)');
    $rules[] = $courtFee($code, 'declaration', 'civil_court', "Declaration without consequential relief ({$label})", 'fixed', 'Court Fees Act 1870, Schedule II, Art. 17(iii) (as amended)');
    $rules[] = $courtFee($code, 'miscellaneous', 'civil_court', "Application or petition ({$label})", 'fixed', 'Court Fees Act 1870, Schedule II, Art. 1 (as amended)');
}
foreach (['punjab' => 'Punjab', 'sindh' => 'Sindh', 'ict' => 'Islamabad'] as $code => $label) {
    $rules[] = $transfer($code, 'cvt', "Capital value tax on immovable property ({$label})", 'کیپیٹل ویلیو ٹیکس', 'Provincial / ICT Finance Act (CVT on immovable property)', 'buyer', ['area_types' => ['urban', 'housing_scheme', 'cantonment']]);
}
$rules[] = $transfer('punjab', 'local-government-fee', 'Local government / TMA fee (Punjab)', 'لوکل گورنمنٹ / ٹی ایم اے فیس', 'Punjab Local Government Act (fee on transfer of immovable property)', 'buyer', ['area_types' => ['urban', 'housing_scheme']]);

return $rules;
