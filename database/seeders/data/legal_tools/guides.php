<?php

/*
| Practice guides (LegalToolsSeeder). Sections: [{heading, heading_ur, body, body_ur}] (plain text,
| blank line = new paragraph). FAQs: [{q, q_ur, a, a_ur}]. References: [{label, act (slug), section}]
| link to the reference library. Summaries of the law for orientation; not legal advice.
*/
return [
    [
        'slug' => 'haq-mehr', 'category' => 'family', 'icon' => 'gem', 'sort_order' => 10,
        'title' => 'Haq Mehr (Dower)', 'title_ur' => 'حق مہر',
        'summary' => 'What dower is, prompt and deferred dower, when it becomes payable, and how a wife recovers it.',
        'summary_ur' => 'مہر کیا ہے، معجل اور مؤجل مہر، یہ کب واجب الادا ہوتا ہے اور بیوی اسے کیسے وصول کرتی ہے۔',
        'sections' => [
            ['heading' => 'What is Haq Mehr', 'heading_ur' => 'حق مہر کیا ہے', 'body' => "Haq Mehr (dower) is the money or property the husband is obliged to give the wife in consideration of the marriage. It is her exclusive property and a debt owed by the husband.\n\nThe amount is fixed in the nikahnama (columns 13 to 16). Where no amount was fixed, the wife is entitled to a proper dower (mehr-e-misl), judged by the dower of women of her family and status.", 'body_ur' => "حق مہر وہ رقم یا جائیداد ہے جو نکاح کے عوض شوہر پر بیوی کو دینا واجب ہے۔ یہ بیوی کی ذاتی ملکیت اور شوہر کے ذمے قرض ہے۔\n\nمہر کی رقم نکاح نامے (کالم 13 تا 16) میں درج ہوتی ہے۔ اگر مقرر نہ ہو تو بیوی مہرِ مثل کی حق دار ہے، یعنی اس کے خاندان اور حیثیت کی خواتین کا مہر۔"],
            ['heading' => 'Prompt and deferred dower', 'heading_ur' => 'مہر معجل اور مؤجل', 'body' => "Prompt dower (mu'ajjal) is payable on demand. Deferred dower (mu'wajjal) is payable on dissolution of marriage by death or divorce, or on a date agreed in the nikahnama.\n\nUnder section 10 of the Muslim Family Laws Ordinance, 1961, where the nikahnama does not specify the mode of payment, the entire dower is presumed payable on demand.", 'body_ur' => "مہر معجل عند الطلب واجب الادا ہے۔ مہر مؤجل موت یا طلاق سے نکاح ختم ہونے پر یا نکاح نامے میں طے شدہ تاریخ پر واجب ہوتا ہے۔\n\nمسلم عائلی قوانین آرڈیننس 1961 کی دفعہ 10 کے تحت اگر نکاح نامے میں ادائیگی کا طریقہ درج نہ ہو تو پورا مہر عند الطلب واجب سمجھا جاتا ہے۔"],
            ['heading' => 'Recovering dower', 'heading_ur' => 'مہر کی وصولی', 'body' => "A suit for recovery of dower lies exclusively in the Family Court (Family Courts Act, 1964, s. 5 and Schedule). Dower in kind (gold, a house, land) can be claimed as such or its value.\n\nThe wife's right to dower survives divorce and dissolution (Dissolution of Muslim Marriages Act, 1939, s. 5). On the husband's death, unpaid dower is a debt of his estate, paid before the heirs take their shares.\n\nCheck the limitation article applicable to the claim (prompt dower runs from demand and refusal; deferred dower from dissolution) in the limitation calculator, and verify the current position in case law.", 'body_ur' => "مہر کی وصولی کا دعویٰ صرف فیملی کورٹ میں دائر ہوتا ہے۔ اشیاء کی صورت میں مقرر مہر (سونا، مکان، زمین) بعینہٖ یا اس کی قیمت کی صورت میں مانگا جا سکتا ہے۔\n\nطلاق یا تنسیخ کے بعد بھی مہر کا حق باقی رہتا ہے۔ شوہر کی وفات پر غیر ادا شدہ مہر ترکے پر قرض ہے جو ورثاء کے حصوں سے پہلے ادا ہوگا۔\n\nدعوے کی میعاد کے لیے میعاد کیلکولیٹر دیکھیں اور تازہ عدالتی نظائر سے تصدیق کریں۔"],
            ['heading' => 'Dower and khula', 'heading_ur' => 'مہر اور خلع', 'body' => 'In a decree of khula the court may require the wife to return benefits received from the husband, usually the dower. Provincial amendments to section 10 of the Family Courts Act set out how much prompt and deferred dower is restored or surrendered; check the provision in force in the province.', 'body_ur' => 'خلع کی ڈگری میں عدالت بیوی کو شوہر سے حاصل شدہ فوائد، عموماً مہر، واپس کرنے کا حکم دے سکتی ہے۔ فیملی کورٹس ایکٹ کی دفعہ 10 میں صوبائی ترامیم مہر کی واپسی کی مقدار طے کرتی ہیں؛ متعلقہ صوبے کا نافذ قانون دیکھیں۔'],
        ],
        'faqs' => [
            ['q' => 'Can the husband reduce the dower after marriage?', 'q_ur' => 'کیا شوہر شادی کے بعد مہر کم کر سکتا ہے؟', 'a' => 'No. The husband cannot reduce it unilaterally. The wife may voluntarily remit all or part of it, but courts look closely at whether the remission was free and informed.', 'a_ur' => 'نہیں، شوہر یکطرفہ طور پر مہر کم نہیں کر سکتا۔ بیوی اپنی مرضی سے مکمل یا جزوی معاف کر سکتی ہے، مگر عدالت دیکھتی ہے کہ معافی آزادانہ اور سوچ سمجھ کر تھی۔'],
            ['q' => 'Is dower lost if the wife files for khula?', 'q_ur' => 'کیا خلع لینے پر مہر ختم ہو جاتا ہے؟', 'a' => 'Not automatically. The court decides what the wife must return, within the limits of the provincial amendment to s. 10 of the Family Courts Act.', 'a_ur' => 'خود بخود نہیں۔ عدالت فیملی کورٹس ایکٹ کی دفعہ 10 کی صوبائی ترمیم کے اندر طے کرتی ہے کہ بیوی کو کیا واپس کرنا ہوگا۔'],
        ],
        'references' => [
            ['label' => 'MFLO 1961, s. 10 (dower payable on demand)', 'act' => 'mflo-1961', 'section' => '10'],
            ['label' => 'DMMA 1939, s. 5 (dower not affected)', 'act' => 'dmma-1939', 'section' => '5'],
            ['label' => 'Family Courts Act 1964, s. 5 and Schedule', 'act' => 'family-courts-act-1964', 'section' => '5'],
            ['label' => 'Family Courts Act 1964, s. 10 (khula and dower)', 'act' => 'family-courts-act-1964', 'section' => '10'],
        ],
    ],
    [
        'slug' => 'talaq', 'category' => 'family', 'icon' => 'file-x', 'sort_order' => 20,
        'title' => 'Talaq (Divorce by the husband)', 'title_ur' => 'طلاق',
        'summary' => 'Pronouncement, notice to the Union Council, the ninety-day period, reconciliation and the certificate of effectiveness.',
        'summary_ur' => 'طلاق کا اعلان، یونین کونسل کو نوٹس، نوے دن کی مدت، صلح کی کوشش اور مؤثر ہونے کا سرٹیفکیٹ۔',
        'sections' => [
            ['heading' => 'The procedure under section 7 MFLO', 'heading_ur' => 'دفعہ 7 کا طریقۂ کار', 'body' => "After pronouncing talaq in any form, the husband must as soon as possible give written notice to the Chairman of the Union Council where the wife resides and give a copy to the wife.\n\nWithin thirty days the Chairman constitutes an Arbitration Council to attempt reconciliation. Failure to give notice is an offence punishable with imprisonment up to one year, a fine up to Rs 5,000, or both.", 'body_ur' => "کسی بھی صورت میں طلاق دینے کے بعد شوہر جلد از جلد بیوی کی رہائش والی یونین کونسل کے چیئرمین کو تحریری نوٹس دے گا اور اس کی نقل بیوی کو دے گا۔\n\nتیس دن کے اندر چیئرمین صلح کے لیے ثالثی کونسل بناتا ہے۔ نوٹس نہ دینا ایک سال تک قید، پانچ ہزار روپے تک جرمانہ یا دونوں کی سزا کا جرم ہے۔"],
            ['heading' => 'When talaq becomes effective', 'heading_ur' => 'طلاق کب مؤثر ہوتی ہے', 'body' => "The talaq takes effect ninety days after the notice is delivered to the Chairman, unless revoked earlier. If the wife is pregnant, it takes effect at the end of the ninety days or the pregnancy, whichever is later.\n\nThe Union Council then issues a certificate that the talaq has become effective. Use the notice-deadline calculator to work out the ninety-day date.", 'body_ur' => "طلاق چیئرمین کو نوٹس ملنے کے نوے دن بعد مؤثر ہوتی ہے، جب تک اس سے پہلے رجوع نہ کیا جائے۔ حمل کی صورت میں نوے دن یا حمل کے اختتام، جو بعد میں ہو، پر مؤثر ہوتی ہے۔\n\nپھر یونین کونسل طلاق مؤثر ہونے کا سرٹیفکیٹ جاری کرتی ہے۔ نوے دن کی تاریخ نوٹس کیلکولیٹر سے معلوم کریں۔"],
            ['heading' => 'Revocation and remarriage', 'heading_ur' => 'رجوع اور دوبارہ نکاح', 'body' => 'The husband may revoke the talaq before it becomes effective. After it becomes effective, the parties may remarry each other without an intervening marriage (halala) unless the termination is for the third time so effective.', 'body_ur' => 'شوہر طلاق مؤثر ہونے سے پہلے رجوع کر سکتا ہے۔ مؤثر ہونے کے بعد فریقین دوبارہ نکاح کر سکتے ہیں، سوائے اس کے کہ یہ تیسری مؤثر طلاق ہو۔'],
            ['heading' => 'Rights after talaq', 'heading_ur' => 'طلاق کے بعد حقوق', 'body' => "The wife is entitled to her unpaid dower (prompt and deferred), maintenance during iddat, and her dowry articles and personal property. Custody and maintenance of children continue to be governed by the welfare of the minor and the father's obligation to maintain.", 'body_ur' => 'بیوی غیر ادا شدہ مہر (معجل و مؤجل)، عدت کا نفقہ اور اپنے جہیز و ذاتی سامان کی حق دار ہے۔ بچوں کی حوالگی بچے کی بہبود سے اور ان کا نفقہ والد کی ذمہ داری سے طے ہوتا ہے۔'],
        ],
        'faqs' => [
            ['q' => 'Is a talaq without notice to the Union Council void?', 'q_ur' => 'کیا یونین کونسل کو نوٹس کے بغیر طلاق کالعدم ہے؟', 'a' => 'Case law has differed. Failure to give notice is an offence, and courts have treated the effect of non-notice differently over time. Check the latest superior-court judgments before advising.', 'a_ur' => 'عدالتی نظائر مختلف رہے ہیں۔ نوٹس نہ دینا جرم ہے اور اس کے اثر پر عدالتوں کی رائے بدلتی رہی ہے؛ مشورہ دینے سے پہلے تازہ فیصلے دیکھیں۔'],
            ['q' => 'Does a triple talaq in one sitting take immediate effect?', 'q_ur' => 'کیا ایک نشست میں تین طلاقیں فوری مؤثر ہوتی ہیں؟', 'a' => 'Under section 7 any form of talaq takes effect only after ninety days from notice. The Arbitration Council procedure still applies.', 'a_ur' => 'دفعہ 7 کے تحت ہر قسم کی طلاق نوٹس کے نوے دن بعد ہی مؤثر ہوتی ہے اور ثالثی کونسل کا طریقۂ کار لاگو رہتا ہے۔'],
        ],
        'references' => [
            ['label' => 'MFLO 1961, s. 7 (talaq)', 'act' => 'mflo-1961', 'section' => '7'],
            ['label' => 'MFLO 1961, s. 8 (other dissolution)', 'act' => 'mflo-1961', 'section' => '8'],
            ['label' => 'MFLO 1961, s. 10 (dower)', 'act' => 'mflo-1961', 'section' => '10'],
        ],
    ],
    [
        'slug' => 'khula', 'category' => 'family', 'icon' => 'door-open', 'sort_order' => 30,
        'title' => 'Khula', 'title_ur' => 'خلع',
        'summary' => 'Dissolution at the wife\'s instance where the spouses cannot live together within the limits prescribed by Allah.',
        'summary_ur' => 'بیوی کی درخواست پر نکاح کا خاتمہ جب میاں بیوی حدود اللہ کے اندر اکٹھے نہ رہ سکیں۔',
        'sections' => [
            ['heading' => 'What khula is', 'heading_ur' => 'خلع کیا ہے', 'body' => "Khula is the wife's right to dissolution of marriage, on returning benefits received from the husband, where she satisfies the court that the spouses cannot live together in harmony within the limits prescribed by Allah. Courts have recognised it since Khurshid Bibi v. Baboo Muhammad Amin (PLD 1967 SC 97).", 'body_ur' => 'خلع بیوی کا وہ حق ہے جس کے تحت وہ شوہر سے حاصل شدہ فوائد واپس کر کے نکاح ختم کروا سکتی ہے جب عدالت مطمئن ہو کہ میاں بیوی حدود اللہ میں رہتے ہوئے ساتھ نہیں رہ سکتے۔ خورشید بی بی بنام بابو محمد امین (PLD 1967 SC 97) سے یہ تسلیم شدہ ہے۔'],
            ['heading' => 'Procedure in the Family Court', 'heading_ur' => 'فیملی کورٹ میں طریقۂ کار', 'body' => "The wife files a suit for dissolution on the ground of khula (DMMA s. 2(ix)) in the Family Court where she resides. After the written statement, the court holds a pre-trial reconciliation under section 10 of the Family Courts Act.\n\nIf reconciliation fails, the court passes a decree for dissolution forthwith and directs restoration of the dower or other benefits as the provincial amendment provides.", 'body_ur' => "بیوی اپنی رہائش کی فیملی کورٹ میں خلع کی بنیاد پر تنسیخِ نکاح کا دعویٰ دائر کرتی ہے۔ جوابِ دعویٰ کے بعد عدالت دفعہ 10 کے تحت صلح کی کوشش کرتی ہے۔\n\nصلح ناکام ہو تو عدالت فوراً تنسیخ کی ڈگری جاری کرتی ہے اور صوبائی ترمیم کے مطابق مہر یا دیگر فوائد کی واپسی کا حکم دیتی ہے۔"],
            ['heading' => 'After the decree', 'heading_ur' => 'ڈگری کے بعد', 'body' => 'The court sends a certified copy of the decree to the Chairman of the Union Council within seven days. The decree becomes effective ninety days after the copy is sent (Family Courts Act s. 21 read with MFLO s. 7). The wife observes iddat.', 'body_ur' => 'عدالت سات دن میں ڈگری کی مصدقہ نقل یونین کونسل کے چیئرمین کو بھیجتی ہے۔ ڈگری نقل بھیجنے کے نوے دن بعد مؤثر ہوتی ہے۔ بیوی عدت گزارتی ہے۔'],
        ],
        'faqs' => [
            ['q' => 'Can the husband appeal a khula decree?', 'q_ur' => 'کیا شوہر خلع کی ڈگری کے خلاف اپیل کر سکتا ہے؟', 'a' => 'Section 14 of the Family Courts Act restricts appeals against decrees for dissolution of marriage, with limited exceptions. Constitutional petitions are sometimes filed; check current case law.', 'a_ur' => 'فیملی کورٹس ایکٹ کی دفعہ 14 تنسیخِ نکاح کی ڈگری کے خلاف اپیل کو محدود کرتی ہے؛ بعض صورتوں میں آئینی درخواست دائر ہوتی ہے، تازہ نظائر دیکھیں۔'],
            ['q' => 'Must the wife prove cruelty for khula?', 'q_ur' => 'کیا خلع کے لیے ظلم ثابت کرنا ضروری ہے؟', 'a' => 'No. Khula rests on the wife\'s aversion and the impossibility of living together; it does not require proof of fault.', 'a_ur' => 'نہیں، خلع بیوی کی نفرت اور ساتھ رہنے کی ناممکنیت پر مبنی ہے؛ قصور ثابت کرنا لازم نہیں۔'],
        ],
        'references' => [
            ['label' => 'DMMA 1939, s. 2(ix)', 'act' => 'dmma-1939', 'section' => '2'],
            ['label' => 'Family Courts Act 1964, s. 10', 'act' => 'family-courts-act-1964', 'section' => '10'],
            ['label' => 'Family Courts Act 1964, s. 21', 'act' => 'family-courts-act-1964', 'section' => '21'],
        ],
    ],
    [
        'slug' => 'dissolution-of-marriage', 'category' => 'family', 'icon' => 'scale', 'sort_order' => 40,
        'title' => 'Dissolution of marriage', 'title_ur' => 'تنسیخِ نکاح',
        'summary' => 'Grounds under the Dissolution of Muslim Marriages Act, 1939, and how a decree is obtained and made effective.',
        'summary_ur' => 'قانونِ تنسیخِ نکاحِ مسلمانان 1939 کی بنیادیں اور ڈگری حاصل کرنے اور مؤثر ہونے کا طریقہ۔',
        'sections' => [
            ['heading' => 'Grounds', 'heading_ur' => 'بنیادیں', 'body' => "Section 2 of the DMMA lists the grounds: the husband's whereabouts unknown for four years; failure to maintain for two years; a second marriage in breach of MFLO s. 6; imprisonment for seven years or more; failure to perform marital obligations for three years; impotence; insanity for two years or a serious disease; the option of puberty; cruelty; and any other ground valid under Muslim law, including khula.", 'body_ur' => 'دفعہ 2 میں بنیادیں درج ہیں: شوہر چار سال سے لاپتہ؛ دو سال نفقہ نہ دینا؛ قانون کے خلاف دوسری شادی؛ سات سال یا زائد قید؛ تین سال ازدواجی فرائض ادا نہ کرنا؛ نامردی؛ دو سال پاگل پن یا موذی مرض؛ خیارِ بلوغ؛ ظلم؛ اور مسلم قانون کی دیگر بنیادیں بشمول خلع۔'],
            ['heading' => 'Choosing and pleading the ground', 'heading_ur' => 'بنیاد کا انتخاب اور بیان', 'body' => 'Plead every ground the facts support, with dates. For non-maintenance, set out the period and any demands; for cruelty, the incidents. Khula is usually pleaded in the alternative.', 'body_ur' => 'حقائق کے مطابق تمام بنیادیں تاریخوں کے ساتھ بیان کریں۔ نفقہ نہ دینے پر مدت اور مطالبات، ظلم پر واقعات درج کریں۔ عموماً خلع متبادل کے طور پر بیان کیا جاتا ہے۔'],
            ['heading' => 'Effect of the decree', 'heading_ur' => 'ڈگری کا اثر', 'body' => "The decree is sent to the Union Council and becomes effective after ninety days (Family Courts Act s. 21). The wife's right to dower is preserved (DMMA s. 5), except to the extent restored in khula.", 'body_ur' => 'ڈگری یونین کونسل بھیجی جاتی ہے اور نوے دن بعد مؤثر ہوتی ہے۔ بیوی کا مہر کا حق برقرار رہتا ہے، سوائے خلع میں واپس کی گئی حد تک۔'],
        ],
        'faqs' => [
            ['q' => 'Where is the suit filed?', 'q_ur' => 'دعویٰ کہاں دائر ہوتا ہے؟', 'a' => 'In the Family Court within whose local limits the wife ordinarily resides, under the rules made under the Family Courts Act.', 'a_ur' => 'اس فیملی کورٹ میں جس کی حدود میں بیوی عام طور پر رہتی ہے۔'],
        ],
        'references' => [
            ['label' => 'DMMA 1939, s. 2', 'act' => 'dmma-1939', 'section' => '2'],
            ['label' => 'DMMA 1939, s. 5', 'act' => 'dmma-1939', 'section' => '5'],
            ['label' => 'MFLO 1961, s. 6 (polygamy)', 'act' => 'mflo-1961', 'section' => '6'],
            ['label' => 'Family Courts Act 1964, s. 21', 'act' => 'family-courts-act-1964', 'section' => '21'],
        ],
    ],
    [
        'slug' => 'child-custody', 'category' => 'family', 'icon' => 'baby', 'sort_order' => 50,
        'title' => 'Child custody (Hizanat) and guardianship', 'title_ur' => 'بچوں کی حوالگی (حضانت) اور سرپرستی',
        'summary' => 'Custody is decided on the welfare of the minor. Traditional age rules guide but do not decide the case.',
        'summary_ur' => 'حوالگی کا فیصلہ بچے کی بہبود پر ہوتا ہے؛ روایتی عمر کے اصول رہنمائی کرتے ہیں مگر فیصلہ کن نہیں۔',
        'sections' => [
            ['heading' => 'Welfare of the minor is paramount', 'heading_ur' => 'بچے کی بہبود اولین ہے', 'body' => "Under sections 7 and 17 of the Guardians and Wards Act, 1890, the court appoints or declares a guardian, or orders custody, according to what is for the welfare of the minor. It considers the minor's age, sex and religion, the character and capacity of the proposed guardian, nearness of kin, the wishes of a deceased parent, existing relations, and the minor's intelligent preference.", 'body_ur' => 'گارڈینز اینڈ وارڈز ایکٹ کی دفعات 7 اور 17 کے تحت عدالت بچے کی بہبود کے مطابق سرپرست مقرر کرتی یا حوالگی کا حکم دیتی ہے۔ عمر، جنس، مذہب، سرپرست کا کردار و صلاحیت، قرابت، متوفی والدین کی خواہش، سابقہ تعلقات اور سمجھدار بچے کی ترجیح دیکھی جاتی ہے۔'],
            ['heading' => 'Hizanat age rules are a guide only', 'heading_ur' => 'حضانت کی عمر صرف رہنمائی ہے', 'body' => 'Classical Hanafi rules give the mother hizanat of a son until about seven and of a daughter until puberty. Pakistani courts treat these as relevant considerations, not fixed entitlements; the mother may lose custody (for example on remarriage to a stranger to the child) and keep it past the age where welfare requires. No calculator can decide custody.', 'body_ur' => 'روایتی حنفی اصول ماں کو بیٹے کی تقریباً سات سال اور بیٹی کی بلوغت تک حضانت دیتے ہیں۔ پاکستانی عدالتیں انہیں متعلقہ عوامل سمجھتی ہیں، مقررہ حق نہیں؛ بہبود کے مطابق ماں حوالگی کھو بھی سکتی ہے اور عمر کے بعد بھی رکھ سکتی ہے۔ کوئی کیلکولیٹر حوالگی کا فیصلہ نہیں کر سکتا۔'],
            ['heading' => 'Visitation and interim orders', 'heading_ur' => 'ملاقات اور عبوری احکامات', 'body' => 'The non-custodial parent is ordinarily allowed visitation (meetings, holidays, video calls). The court can make interim custody and visitation orders (GWA s. 12) and restrain removal of the child from its jurisdiction (s. 26).', 'body_ur' => 'غیر حاضن والدین کو عموماً ملاقات (ملاقاتیں، تعطیلات، ویڈیو کال) کی اجازت ملتی ہے۔ عدالت عبوری حوالگی و ملاقات کا حکم دے سکتی ہے اور بچے کو حدود سے باہر لے جانے سے روک سکتی ہے۔'],
            ['heading' => 'Guardianship of property', 'heading_ur' => 'جائیداد کی سرپرستی', 'body' => "Custody (hizanat) is distinct from guardianship (wilayat). The father is ordinarily the natural guardian of the minor's person and property; dealing with a minor's immovable property needs the court's permission where a guardian is appointed by the court (GWA s. 29).", 'body_ur' => 'حضانت اور ولایت الگ ہیں۔ عام طور پر والد بچے کی ذات اور جائیداد کا فطری سرپرست ہے؛ عدالتی سرپرست کو نابالغ کی غیر منقولہ جائیداد کے معاملات کے لیے عدالت کی اجازت درکار ہے۔'],
        ],
        'faqs' => [
            ['q' => 'Does the father lose guardianship if the mother has custody?', 'q_ur' => 'کیا ماں کے پاس حوالگی سے والد کی ولایت ختم ہو جاتی ہے؟', 'a' => 'No. The father remains the natural guardian and is bound to maintain the child, while the mother has physical custody.', 'a_ur' => 'نہیں، والد فطری سرپرست رہتا ہے اور نفقہ کا پابند ہے جبکہ ماں کے پاس جسمانی حوالگی ہوتی ہے۔'],
            ['q' => 'Which court hears custody cases?', 'q_ur' => 'حوالگی کا مقدمہ کون سی عدالت سنتی ہے؟', 'a' => 'The Family Court, which acts as Guardian Judge for custody and guardianship matters.', 'a_ur' => 'فیملی کورٹ، جو حوالگی اور سرپرستی کے معاملات میں گارڈین جج کے طور پر کام کرتی ہے۔'],
        ],
        'references' => [
            ['label' => 'Guardians and Wards Act 1890, s. 7', 'act' => 'gwa-1890', 'section' => '7'],
            ['label' => 'Guardians and Wards Act 1890, s. 12', 'act' => 'gwa-1890', 'section' => '12'],
            ['label' => 'Guardians and Wards Act 1890, s. 17', 'act' => 'gwa-1890', 'section' => '17'],
            ['label' => 'Guardians and Wards Act 1890, s. 25', 'act' => 'gwa-1890', 'section' => '25'],
        ],
    ],
    [
        'slug' => 'maintenance-nafaqah', 'category' => 'family', 'icon' => 'hand-coins', 'sort_order' => 60,
        'title' => 'Maintenance (Nafaqah)', 'title_ur' => 'نان نفقہ',
        'summary' => 'The husband\'s duty to maintain his wife and the father\'s duty to maintain children; how courts fix amounts.',
        'summary_ur' => 'شوہر پر بیوی اور والد پر بچوں کے نفقہ کی ذمہ داری؛ عدالتیں رقم کیسے طے کرتی ہیں۔',
        'sections' => [
            ['heading' => 'Who is entitled', 'heading_ur' => 'کون حق دار ہے', 'body' => 'A wife is entitled to maintenance during the marriage and during iddat after divorce. A father must maintain his children: sons until they can earn, daughters until marriage. Maintenance of a wife who refuses without lawful cause to live with her husband is a disputed question decided on facts.', 'body_ur' => 'بیوی نکاح کے دوران اور طلاق کے بعد عدت میں نفقہ کی حق دار ہے۔ والد بیٹوں کا کمانے کے قابل ہونے تک اور بیٹیوں کا شادی تک نفقہ دینے کا پابند ہے۔ بلاوجہ شوہر کے ساتھ رہنے سے انکار کرنے والی بیوی کا نفقہ حقائق پر منحصر ہے۔'],
            ['heading' => 'How amounts are fixed', 'heading_ur' => 'رقم کیسے طے ہوتی ہے', 'body' => "There is no statutory formula. The court considers the husband's or father's income and means, the family's standard of living, the needs of the wife and children (food, housing, education, health), and may increase the amount annually (provincial amendments allow an annual increase where the decree is silent).\n\nThe maintenance worksheet helps organise these facts; it does not produce an amount the court must award.", 'body_ur' => "کوئی قانونی فارمولا نہیں۔ عدالت شوہر یا والد کی آمدنی و وسائل، خاندان کا معیارِ زندگی اور بیوی بچوں کی ضروریات (خوراک، رہائش، تعلیم، صحت) دیکھتی ہے، اور سالانہ اضافہ بھی کر سکتی ہے۔\n\nنفقہ ورک شیٹ ان حقائق کو منظم کرنے میں مدد دیتی ہے؛ یہ عدالت کی پابند رقم نہیں بتاتی۔"],
            ['heading' => 'Remedies', 'heading_ur' => 'دادرسی', 'body' => 'A suit for maintenance lies in the Family Court, which may grant interim maintenance at any stage (Family Courts Act s. 17A). Alternatively, the wife may approach the Union Council Chairman under MFLO s. 9. Past maintenance can be claimed for the period allowed by limitation and case law.', 'body_ur' => 'نفقہ کا دعویٰ فیملی کورٹ میں ہوتا ہے جو کسی بھی مرحلے پر عبوری نفقہ دے سکتی ہے۔ بیوی دفعہ 9 کے تحت یونین کونسل سے بھی رجوع کر سکتی ہے۔ گزشتہ نفقہ میعاد اور نظائر کے مطابق مانگا جا سکتا ہے۔'],
        ],
        'faqs' => [
            ['q' => 'Is there a fixed percentage of salary?', 'q_ur' => 'کیا تنخواہ کا کوئی مقررہ فیصد ہے؟', 'a' => 'No. Courts decide on the facts of each case; any percentage is an assumption you choose, not a rule.', 'a_ur' => 'نہیں، عدالت ہر مقدمے کے حقائق پر فیصلہ کرتی ہے؛ کوئی بھی فیصد آپ کا مفروضہ ہے، قانون نہیں۔'],
        ],
        'references' => [
            ['label' => 'MFLO 1961, s. 9', 'act' => 'mflo-1961', 'section' => '9'],
            ['label' => 'Family Courts Act 1964, s. 17A', 'act' => 'family-courts-act-1964', 'section' => '17A'],
            ['label' => 'DMMA 1939, s. 2(ii)', 'act' => 'dmma-1939', 'section' => '2'],
        ],
    ],
    [
        'slug' => 'inheritance-wirasat', 'category' => 'family', 'icon' => 'users', 'sort_order' => 70,
        'title' => 'Inheritance (Wirasat) under Muslim law', 'title_ur' => 'مسلم قانون کے تحت وراثت',
        'summary' => 'Order of deductions, Quranic sharers, residuaries, exclusion, ʿAwl, Radd, section 4 MFLO and the succession process.',
        'summary_ur' => 'ترکے سے کٹوتیوں کی ترتیب، اصحاب الفروض، عصبات، حجب، عول، رد، دفعہ 4 اور وراثتی کارروائی۔',
        'sections' => [
            ['heading' => 'Order of payment from the estate', 'heading_ur' => 'ترکے سے ادائیگی کی ترتیب', 'body' => "From the deceased's estate are paid, in order: funeral and burial expenses; debts (including unpaid dower); bequests (wasiyyat) up to one-third of what remains, and not to an heir without the other heirs' consent; then the remainder is distributed among the heirs.", 'body_ur' => 'ترکے سے ترتیب وار ادا ہوتے ہیں: تجہیز و تکفین؛ قرض (بشمول غیر ادا شدہ مہر)؛ بقیہ کے ایک تہائی تک وصیت، اور وارث کے حق میں وصیت دیگر ورثاء کی رضامندی کے بغیر نہیں؛ پھر باقی ورثاء میں تقسیم۔'],
            ['heading' => 'Sharers and residuaries', 'heading_ur' => 'اصحاب الفروض اور عصبات', 'body' => "Sharers (ashab al-furud) take fixed fractions: the husband 1/2 or 1/4, the wife or wives 1/4 or 1/8, the mother 1/3 or 1/6, the father 1/6 (plus residue), daughters 1/2 or 2/3 when there is no son, and sisters and half-siblings in defined cases.\n\nResiduaries (asaba), led by sons, take what is left; a son takes twice the share of a daughter.", 'body_ur' => "اصحاب الفروض مقررہ حصے لیتے ہیں: شوہر 1/2 یا 1/4، بیوی 1/4 یا 1/8، والدہ 1/3 یا 1/6، والد 1/6 (مع عصبہ)، بیٹے کی عدم موجودگی میں بیٹیاں 1/2 یا 2/3، اور بہنیں مخصوص صورتوں میں۔\n\nعصبات، جن میں بیٹے سرِ فہرست ہیں، باقی ترکہ لیتے ہیں؛ بیٹے کا حصہ بیٹی سے دگنا ہے۔"],
            ['heading' => 'Exclusion, ʿAwl and Radd', 'heading_ur' => 'حجب، عول اور رد', 'body' => "Nearer heirs exclude more remote ones (hajb): a son excludes brothers; the father excludes brothers and the grandfather.\n\nʿAwl: when fixed shares add up to more than the estate, every share is reduced proportionately.\n\nRadd: when shares add up to less and there is no residuary, the surplus returns to the sharers other than the spouse in proportion, under the Hanafi school (the spouse takes the surplus only when no other heir exists).", 'body_ur' => "قریبی وارث دور والے کو محروم کرتا ہے (حجب): بیٹا بھائیوں کو اور والد بھائیوں اور دادا کو۔\n\nعول: جب مقررہ حصوں کا مجموعہ ترکے سے زیادہ ہو تو ہر حصہ تناسب سے کم ہوتا ہے۔\n\nرد: جب حصے کم ہوں اور کوئی عصبہ نہ ہو تو حنفی فقہ میں بقیہ شریکِ حیات کے علاوہ اصحاب الفروض کو تناسب سے لوٹتا ہے۔"],
            ['heading' => 'Section 4 MFLO: orphaned grandchildren', 'heading_ur' => 'دفعہ 4: یتیم پوتے نواسے', 'body' => 'Where a son or daughter died before the propositus, their children take, per stirpes, the share the parent would have taken if alive. The Federal Shariat Court held this section repugnant to Islamic injunctions (PLD 2000 FSC 1), but the appeal is pending, so the section continues to apply. The calculator lets you switch it on or off.', 'body_ur' => 'اگر بیٹا یا بیٹی مورث سے پہلے فوت ہو جائے تو اس کی اولاد وہ حصہ لیتی ہے جو والدین کو زندہ ہونے پر ملتا۔ وفاقی شرعی عدالت نے اسے اسلامی احکام کے منافی قرار دیا (PLD 2000 FSC 1) مگر اپیل زیرِ التوا ہے، اس لیے دفعہ نافذ ہے۔ کیلکولیٹر میں اسے آن یا آف کیا جا سکتا ہے۔'],
            ['heading' => 'Succession process', 'heading_ur' => 'وراثتی کارروائی', 'body' => 'Land is transferred to heirs by inheritance mutation (intiqal-e-wirasat) in the revenue record or through the land record centre. Bank accounts, shares and other movables need a succession certificate (Succession Act, 1925, s. 372) or, in Punjab, a letter of administration or succession certificate through NADRA under the Punjab Letters of Administration and Succession Certificates Act, 2021. Verify the current procedure in the province.', 'body_ur' => 'زمین ورثاء کو انتقالِ وراثت کے ذریعے ریونیو ریکارڈ یا اراضی ریکارڈ سنٹر میں منتقل ہوتی ہے۔ بینک اکاؤنٹس اور حصص کے لیے سرٹیفکیٹ وراثت درکار ہے؛ پنجاب میں نادرا کے ذریعے بھی جاری ہوتا ہے۔ متعلقہ صوبے کا موجودہ طریقۂ کار دیکھیں۔'],
        ],
        'faqs' => [
            ['q' => 'Do Hanafi and Jafari (Shia) shares differ?', 'q_ur' => 'کیا حنفی اور جعفری حصوں میں فرق ہے؟', 'a' => 'Yes, significantly: Jafari law has no ʿAwl, different exclusion rules and does not give the residue to agnates in the same way. The calculator supports both, with full support for first-class heirs under Jafari law.', 'a_ur' => 'جی ہاں، نمایاں فرق ہے: جعفری فقہ میں عول نہیں، حجب کے اصول مختلف ہیں اور عصبات کو اسی طرح باقی نہیں ملتا۔ کیلکولیٹر دونوں کی حمایت کرتا ہے۔'],
            ['q' => 'Can a father disinherit a child by a will?', 'q_ur' => 'کیا والد وصیت سے بچے کو محروم کر سکتا ہے؟', 'a' => 'No. Shares of heirs are fixed by law; a will cannot exceed one-third or, without consent, favour an heir.', 'a_ur' => 'نہیں، ورثاء کے حصے قانون سے مقرر ہیں؛ وصیت ایک تہائی سے زیادہ یا رضامندی کے بغیر کسی وارث کے حق میں نہیں ہو سکتی۔'],
        ],
        'references' => [
            ['label' => 'MFLO 1961, s. 4', 'act' => 'mflo-1961', 'section' => '4'],
            ['label' => 'Punjab Land Revenue Act 1967, s. 42 (mutation)', 'act' => 'punjab-land-revenue-act-1967', 'section' => '42'],
            ['label' => 'Succession Act, 1925, s. 372 (succession certificate)'],
        ],
    ],
];
