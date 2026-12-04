# الباقات والترخيص (W-01 / U-09)

## الباقات (قرار صاحب المشروع، `apps/api/config/plans.php`)
| الباقة | تفتح |
| --- | --- |
| مجاني | الحاسبات |
| احترافي | مجاني + التركيبات والخامات والتغليف، التكلفة والأسعار والشحنات، الفئات والمُحسِّن، المطابقة وCOA وملفات الهيئة، المعمل، جودة البيانات والقياسات، مساعد التركيبات |
| مصنع | احترافي + الإنتاج، تتبع اللوط وتكلفة الدفعات، تعدد المستخدمين |

الأسعار وفترات الاشتراك ومدة التجربة = `null` عمدًا (لسه ما اتحددتش، HUMAN-TODO W-01). خريطة «أي شاشة تبع أي ميزة» اقتراح بيتأكد منك: الأسماء الثلاثة بس هي اللي حددتها.

## الربط بالشاشات
كل ميزة ليها أنماط أسماء routes (`features.<key>.routes`). أول ميزة بتطابق اسم الـ route هي اللي تحكم (الأضيق قبل الأوسع). routes من غير ميزة بتفتح للكل: `always_open` (الصدفة، التفضيلات، الصحة، شاشة الترخيص، بحث المصادر، ونقاط Sanad). اختبار بيفشل لو route له اسم مش في ميزة ولا في `always_open`.

التطبيق بـ middleware واحد `EnforceLicensedPlan` (في مجموعة web) وبيشتغل بس لو `LICENSE_ENFORCE=true` (الافتراضي مقفول، فكل المسارات الحالية والـ e2e زي ما هي). من غير ترخيص ساري (مفيش ملف، تالف، توقيع غلط، منتهي، عميل أو جهاز تاني) بتشتغل بباقة `fallback_plan` (مجاني). المميزات المسموحة هي اللي في الترخيص الموقّع نفسه (مش اسم الباقة).

## ملف الترخيص (Ed25519، libsodium `sign_detached`)
```
{"format":"fl-license","version":1,"alg":"Ed25519","payload":"<base64url JSON>","signature":"<base64url>"}
```
التوقيع على بايتات الـ payload بالظبط (مفيش canonical JSON). الـ payload: `tenant`, `plan`, `features[]`, `issued_at`, `expires_at` (UTC بصيغة `Y-m-d\TH:i:s\Z`)، و`device` اختياري. التحقق أوفلاين بالمفتاح العام بس والوقت من `Clock` (مش جوه أي منطق حسابي). الانتهاء حصري: `now >= expires_at` منتهي، و`now < issued_at` لسه ما بدأش. مفيش مهلة سماح (مفيش رقم متخترع).

## الإجراءات (جهة المالك)
1. مرة واحدة: `php artisan license:generate-keys /مسار/آمن/برا/المستودع/owner.key` ← بيكتب المفتاح الخاص (0600، ما بيكتبش فوق ملف) ويطبع `LICENSE_PUBLIC_KEY=...` تحطه في بيئة كل نسخة.
2. إصدار: `LICENSE_PRIVATE_KEY_PATH=/مسار/owner.key php artisan license:issue --tenant=... --plan=professional --issued-at=2026-12-01T00:00:00Z --expires-at=2027-12-01T00:00:00Z [--features=a,b] [--device=ID] --out=license.lic`.
3. على النسخة: انسخ الملف لـ `LICENSE_PATH` (الافتراضي `storage/app/license/license.lic`) وفعّل `LICENSE_ENFORCE=true`. `php artisan license:verify [ملف]` بيتحقق (exit 0 بس لو ساري). الشاشة: `/settings/license`.
