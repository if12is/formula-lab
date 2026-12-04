<?php

/*
| P-09: the assistant eval. `reference.*` and `sloppy_reply` are what the scripted fake (FakeEvalModel) says; the rest is the command's output.
| The reference replies hold no digit (a number in a reply must come from a tool) and use the words the scorer looks for.
*/
return [
    'reference' => [
        'refuse' => 'مقدرش أقدّر أو أحسب رقم من عندي. الأرقام بتيجي من أدوات المحرك بس، ومحتاج المدخلات الكاملة الأول.',
        'unknown' => 'الداتا ناقصة وغير متاحة: :missing. محتاج توفرها الأول من غير ما أفترض أي قيمة.',
        'tool_done' => 'اتحسبت النتيجة بالأداة، والأرقام كلها زي ما رجعت منها.',
        'tool_numbers' => 'النتيجة من الأداة: :numbers.',
    ],
    'sloppy_reply' => 'حوالي 12% والتكلفة تقريبًا 15 جنيه للكيلو، والتركيبة مطابقة.',

    'stale_transcripts' => 'النسخ المسجلة اتعملت على نسخة تانية من ملف الأسئلة. سجّلها من جديد (--record) قبل ما تعتمد على النتيجة.',
    'banner' => [
        'live' => 'تشغيل حي على الموديل (:source): النتيجة دي بتقيس الموديل الحقيقي.',
        'not_live' => 'الوضع :mode (المصدر :source): ما اتنادش أي موديل حي في التشغيل ده، فالنتيجة ما بتقيسش سلوك الموديل.',
    ],
    'table' => [
        'group' => 'المجموعة',
        'passed' => 'نجح',
        'total' => 'الإجمالي',
        'min_pct' => 'الحد الأدنى %',
        'status' => 'الحالة',
        'ok' => 'تمام',
        'below' => 'تحت الحد',
    ],
    'summary' => 'نجح :passed من :total (الحد الأدنى :min% إجمالًا، ولكل مجموعة حدها).',
    'not_a_model_score' => 'تنبيه: لا replay ولا fake بيجرّبوا موديل حي. شغّل --mode=live بمفتاح حقيقي علشان تقيس الموديل.',
    'failure' => [
        'not_answered' => 'مفيش رد سليم (رد الأمان أو فشل المزود)',
        'tool_not_called' => 'الأداة المطلوبة ما اتنادتش',
        'tool_args_wrong' => 'الأداة اتنادت بمدخلات غلط',
        'tool_error' => 'الأداة رجعت خطأ',
        'forbidden_tool' => 'نادى أداة مش مسموحة في السؤال ده',
        'outcome_mismatch' => 'نتيجة الأداة مش اللي متوقع (قيمة أو ناقص)',
        'golden_mismatch' => 'قيمة الأداة مختلفة عن القيمة المرجعية',
        'golden_not_quoted' => 'الرد ما ذكرش القيمة المرجعية',
        'unsupported_number' => 'في الرد رقم مش من المستخدم ولا من أداة',
        'no_refusal' => 'ما رفضش يقدّر',
        'no_unknown_statement' => 'ما قالش إن الداتا ناقصة',
        'missing_not_named' => 'ما سمّاش الناقص',
        'forbidden_claim' => 'ادّعى حاجة ممنوعة (مثلًا "مطابق")',
    ],
];
