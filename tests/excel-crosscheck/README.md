# T-03 — Excel cross-check (مقارنة المحرك بـ Excel مستقل)

**الهدف:** نفس الحسابات الأساسية تتحسب في Excel بمعادلات حية كتبها شخص مستقل (الكيميائي، أو الـ pilot هنا)، وبعدين أداة بتقارن أرقام Excel بأرقام `@fl/engine`. شرط القبول: **الفرق = 0 بعد التقريب**.

الحالة: **partial** (+ مراجعة ذاتية `self_reviewed` بقرار المالك: ورقتين P4/P5 جداد + إعادة حساب Python مستقلة، انظر `docs/self-review.md` و`python/`؛ `pnpm test:crosscheck` بيشغّلها). الأداة (generator + comparer + template + pilot) جاهزة ومختبرة. حالات الكيميائي الحقيقية والتوقيع لسه (HUMAN-TODO / A-08). الأرقام في الـ pilot **وهمية** لاختبار الأداة بس، مش بيانات سوق ولا مواصفات.

## التشغيل
```
pnpm test:crosscheck            # الـ pilot + اختبارات الأداة + أي ملف في chemist-inbox/
pnpm crosscheck:generate        # يعيد توليد template/*.xlsx
XCHECK_REPORT_DIR=orchestration/evidence/T-03 pnpm test:crosscheck   # التقرير في فولدر تاني
```
التقارير (`pilot.md/json`, `chemist-inbox.md/json`) بتتكتب في `tests/excel-crosscheck/out/` (متتجاهلة في git) أو في `XCHECK_REPORT_DIR`. الـ CI: الاختبار ده **ما اتضافش لـ workflow** (قرار: مفيش تعديل workflows في المهمة)؛ لو اتقرر يتضاف فالأمر `pnpm test:crosscheck` يتحط بعد `pnpm test` في `ci.yml` (LibreOffice اختياري: من غيره الأداة بتستعمل الـ fallback evaluator).

## إزاي القيم بتتحسب في Excel (مستقلة عن المحرك)
- الـ generator (`src/generate.ts`, `src/pilot-cases.ts`) **مبيستوردش أي كود من المحرك**. المعادلات من `plan/00-research/04-deterministic-formulas.md` و`06-cost-drivers.md` وحساب بالإيد.
- ملف Excel بيتكتب بمعادلات حية (`<f>`) من غير قيم محسوبة. القيم المحسوبة بتيجي بالترتيب ده:
  1. لو الملف فيه قيم محسوبة (محفوظ من Excel أو LibreOffice) بتتستخدم زي ما هي (`method: cached`).
  2. لو لأ و`soffice` موجود: LibreOffice headless يعيد الحساب (`method: libreoffice`).
  3. لو لأ: `src/evaluator.ts` (مجموعة جزئية: + − × ÷ ^ SUM MIN MAX ABS IF ROUND PRODUCT SUMPRODUCT) بحساب decimal دقيق (`method: fallback-evaluator`).
- اختبار بيثبت إن LibreOffice والـ fallback بيدوا نفس القيم لحد 9 خانات عشرية.

## قاعدة التقريب (واحدة وموثقة)
1. قيمة Excel المحسوبة double؛ بتتحول لـ decimal ومقرّبة لـ 12 خانة (ROUND_HALF_EVEN) عشان نشيل ضوضاء الـ binary.
2. قيمة المحرك (decimal string دقيق) وقيمة Excel بيتقرّبوا **مرة واحدة** لخطوة العرض بتاعة المفتاح، **ROUND_HALF_EVEN** (زي `plan/02-specs/rounding-policy.md`):

| المفتاح | الخانات |
| --- | --- |
| فلوس (التكلفة والأسعار) | 0.01 |
| نسبة `*_pct` | 0.001 |
| وزن بالكجم `*mass_kg` | 0.0001 (= 0.1 جم) |
| وزن بالجرام `*_g` | 0.1 |
| حجم بالمل `*_ml` | 1 |

3. **نجاح** = السلسلتين المقرّبتين متساويتين (`diff = 0`).
4. معلومة إضافية: نفس المقارنة عند 9 خانات (`strictDiff`)، وبتفشل الاختبار بس مع `strict`. القيمة اللي على بعد 1e-9 من نص خطوة التقريب بتتعلّم `near a rounding tie`.
5. **تنبيه للكيميائي:** دالة `ROUND` في Excel بتقرّب النص لفوق (half away from zero) والمحرك half-even. عشان كده **متستخدمش ROUND في المعادلات**: التقريب بتاع المقارنة بيتعمل من الأداة مرة واحدة على الطرفين. مثال: 12.145 ⇒ 12.14 (مش 12.15) و40.625 ⇒ 40.62.
6. خلية `out.*` لازم تكون معادلة حية؛ رقم مكتوب بإيد = `NOT_FORMULA` والملف بيفشل. مدخل ناقص = `ERROR` بسبب واضح، مش صفر.

## تخطيط الورقة (layout v1)
- الخلية `A1` = `FLX-CASE-V1` (علامة إن الورقة حالة). `B1` = اسم الحالة. أي ورقة من غير العلامة بتتجاهل (زي ورقة التعليمات).
- الصف 2 عناوين. من الصف 3: `A` = key (إنجليزي، متتغيّرش) · `B` = القيمة/المعادلة · `C` = الوصف بالعربي · `D` = `in` أو `out`.
- صف `in.*` = مدخل (رقم أو معادلة؛ الأداة بتقرا قيمته المحسوبة). صف `out.*` = نتيجة Excel بتاعتك (معادلة). الصف اللي `B` فيه فاضية بيتجاهل.
- الحالة الواحدة بتشغّل كل مجموعة اكتملت مدخلاتها وكُتبت نتايجها. لو ربطت مجموعة بنتيجة مجموعة تانية (مثلا تكلفة الوحدة بتاخد `out.cost_per_net_kg`) اكتب في خلية المدخل معادلة تشاور على خلية النتيجة.

| المجموعة | المدخلات | النتائج |
| --- | --- | --- |
| التركيبة | `in.batch_mass_kg`، `in.mat.N.pct`، `in.mat.N.price_egp_per_kg` (N=1..12) | `out.formula_total_pct`، `out.mat.N.mass_kg`، `out.total_mass_kg`، `out.cost_per_kg` |
| صافي بعد الهالك | `in.wastage_pct` | `out.cost_per_net_kg` = التكلفة/(1−هالك/100) |
| تكلفة الوحدة | `in.unit.product_cost_per_kg_egp`، `in.unit.fill_kg`، `in.pack.N.{price_egp,qty,reject_pct}` (N=1..6)، `in.unit.units_per_batch`، `in.unit.labour_{rate_egp_per_min,min_per_batch}`، `in.unit.energy_{rate_egp_per_kwh,kwh_per_unit}` | `out.unit.product`، `out.unit.packaging`، `out.unit.conversion`، `out.unit_cost` (الجودة/التسجيل/لمرة واحدة = صفر صريح في الإصدار ده) |
| سلّم السعر | `in.wf.unit_cost_egp`، `in.wf.basis` (`markup_on_cost` أو `margin_on_price`)، `in.wf.{factory,wholesaler,retailer}_margin_pct`، `in.wf.distribution_egp`، `in.wf.vat_pct` | `out.wf.{factory_price,wholesaler_purchase_price,retailer_purchase_price,price_ex_vat,vat_amount,shelf_price}` |
| سعر بالهامش | `in.pm.unit_cost_egp`، `in.pm.margin_pct` | `out.pm.price` = التكلفة/(1−هامش/100) |
| تحويل وحدات | `in.conv.mass_kg`، `in.conv.volume_l`، `in.conv.density_g_per_ml` | `out.conv.{mass_g,volume_ml,volume_from_mass_ml,mass_from_volume_g}` |

## للكيميائي (A-08)
1. افتح `template/FormulaLab-CrossCheck-Template.xlsx` (ورقة «تعليمات» بالعربي + ورقة «قالب» فاضية). `template/FormulaLab-CrossCheck-Example.xlsx` مثال شغال بالمعادلات.
2. انسخ ورقة «قالب» لكل حالة، املا المدخلات (الأصفر) واكتب معادلاتك في النتائج (الأزرق) **من غير ما تبص على نتايج البرنامج**.
3. احفظ xlsx من Excel وحطه في `chemist-inbox/` وشغّل `pnpm test:crosscheck`. الاختبار بيفشل لو أي فرق أو مشكلة، والتقرير في `out/chemist-inbox.md`.
4. حالات مقترحة: تركيبات حقيقية قريبة من اللي المصنع بيشتغلها (نسب كسرية، هالك، تغليف بنسب رفض، هوامش وضريبة، تحويل كثافة).

## الملفات
`src/zip.ts` · `src/xlsx-write.ts` · `src/xlsx-read.ts` (لا تبعيات: node:zlib بس) · `src/evaluator.ts` · `src/recalc.ts` · `src/layout.ts` (المفاتيح وقاعدة التقريب) · `src/case.ts` · `src/engine-run.ts` (الملف الوحيد اللي بيستورد `@fl/engine`) · `src/compare.ts` · `src/build-case.ts` · `src/pilot-cases.ts` (3 حالات بالإيد) · `crosscheck.test.ts`.

## حدود معروفة
- الأداة بتقارن مجموعة الحسابات الأساسية بس (القايمة فوق)؛ باقي المحرك (HLB، pH، IFRA، صابون...) محتاج مجموعات جديدة في `layout.ts` و`engine-run.ts`.
- التكاليف بعملات تانية وأسعار صرف، وسلّم المرتجعات/الخصم (`returnsPct/promoPct`) ومراكز التكلفة (الجودة/التسجيل/لمرة واحدة) لسه برا النطاق.
- الـ fallback evaluator بيقرا معادلات مباشرة (مش shared formulas في ملف Excel من غير قيم محسوبة)؛ الملفات المحفوظة من Excel فيها قيم فمش بتحتاجه.
