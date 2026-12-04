<?php

return [
    'command' => [
        'out_required' => 'لازم --out باسم ملف مش موجود (الأمر ما بيكتبش فوق ملف).',
        'exported' => 'اتكتب ملف المزامنة في :path (:rows سجل، المعرّف :snapshot). الملف فيه التركيبات كنص مقروء، احفظه كأنه تركيبة.',
    ],

    'errors' => [
        'schema_unreadable' => 'ملف مخطط النسخة الأوفلاين مش مقروء: :path.',
        'unknown_tenant' => 'مفيش عميل بالمعرّف :tenant.',
        'out_exists' => 'الملف :path موجود (الأمر ما بيكتبش فوق ملف).',
        'tenant_missing' => 'لازم --tenant بمعرّف العميل.',
    ],
];
