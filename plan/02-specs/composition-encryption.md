# تشفير التركيبات at-rest (U-02) — التصميم، المفاتيح، ومذكرة التهديدات

## الفكرة (envelope encryption)
- **مفتاح بيانات لكل عميل (tenant)**: 32 بايت عشوائي، بيتولّد أول مرة العميل يحفظ تركيبة.
- **المفتاح الرئيسي** `APP_MASTER_KEY` (من بيئة السيرفر بس، ما بيتكتبش في الريبو ولا في قاعدة البيانات ولا في نسخها الاحتياطية) بيلفّ (wrap) مفتاح بيانات كل عميل. اللي بيتخزن في `tenants.wrapped_data_key` هو الشكل الملفوف بس: `v1.<بصمة المفتاح الرئيسي>.<مشفر>`.
- **الخوارزمية**: XChaCha20-Poly1305 (AEAD) من libsodium (ملحق `sodium` جاي مع PHP، **مفيش dependency جديدة**). nonce عشوائي 24 بايت لكل قيمة. الـ AAD بيربط القيمة بالعميل واسم العمود (`formula-lab:v1:<tenant>:formula_lines.percent_ww`) وبيربط المفتاح الملفوف بالعميل، فالقيمة المنسوخة لعميل أو عمود تاني ما بتتفتحش.
- **الشكل المخزن للقيمة**: `enc:v1:<base64url>`.
- الكود: `App\Support\Crypto\{Aead,MasterKeys,KeyWrapper}` · `App\Services\Crypto\{TenantKeyring,CompositionCipher}` · الـ cast `App\Casts\EncryptedComposition` + trait `HasEncryptedComposition` على `FormulaLine`.

## إيه اللي بيتشفّر وإيه اللي بيفضل واضح
المحرك والـ hash **ما اتغيروش**: الـ cast بيفك التشفير قبل أي نداء للمحرك والمحرك عمره ما شاف مفتاح. بصمة النسخة (`formula_versions.hash`) بتتحسب من الشكل القانوني (canonical) للقيم الصريحة، فبتفضل مطابقة قبل وبعد التشفير (اختبار بيثبت ده).

| يتشفّر (`formula_lines`) | يفضل واضح (metadata للبحث والترتيب) |
| --- | --- |
| `trade_material_id` (الخامة) | `id`, `formula_version_id`, `line_no` |
| `percent_ww` (النسبة) | `is_qs` (هل السطر q.s.) |
| `addition_temp_c` (حرارة الإضافة) | `phase` (اسم المرحلة) |

وكل الباقي زي ما هو: `formulas` (كود، اسم، نوع المنتج، فئة، تكلفة الوحدة، ضريبة، ادعاءات)، `formula_versions` (رقم، بصمة، حالة، سبب، وقت)، خامات وأسعار ومصادر، `formula_process_steps`.

### اللي اتغيّر بسبب التشفير (تنازلات معلنة)
1. **ما فيش استعلام/فلترة/ترتيب على الأعمدة المشفرة.** مفيش في الكود دلوقتي استعلام زي ده (اتأكدت بالبحث)؛ أي ميزة «أنهي تركيبات بتستخدم الخامة X» لازم تتعمل بفك التشفير في الذاكرة لعميل واحد أو بفهرس مخصص (قرار منك: HUMAN-TODO).
2. **الـ foreign key على `trade_material_id` اتشال** (مستحيل على نص مشفر) وكمان الفهرس. بدله `CreateFormulaVersionAction` بيرفض خامة مش موجودة بـ `InvalidFormulaVersionException::unknownMaterial`. الكتابة المباشرة في SQL ممكن تدخل معرّف غلط (القراءة بعدها بتفشل في العلاقة مش بتطلع قيمة).
3. **قيد 0..100 على `percent_ww` في القاعدة اتشال** (نص مشفر). الفورم ريكويست (`percent_over_100`) هو اللي بيفرضه. قيد «السطر غير q.s. لازم له نسبة» (`formula_lines_percent_check`) لسه شغال (NULL = NULL).
4. القيمة `NULL` مبتتشفرش: بتبان إن سطر q.s. ملوش نسبة، وإن سطر ملوش حرارة إضافة (ده كمان ظاهر من `is_qs`).

## النسخ المخزّنة من التركيبة (متابعة U-02، قرار المالك 23)
نفس الـ cipher ونفس مفتاح العميل (`CompositionCipher` + `TenantKeyring`)، من غير آلية تانية. الأعمدة فضلت بنفس النوع: عمود jsonb بيخزّن نص واحد `"enc:v1:..."` (JSON string)، وعمود text بيخزّن `enc:v1:...`؛ الـ casts: `EncryptedJson` وكمان `EncryptedComposition::TEXT`، والـ trait `HasEncryptedComposition` بيشفّر قبل الحفظ. ملحوظة: مفاتيح الكائن بترجع بالترتيب اللي اتحفظت بيه (jsonb كان بيرتبها الأقصر أولًا؛ الصفوف القديمة المرحّلة بتفضل بترتيبها، والجديدة بترتيب الإدخال) ومفيش حاجة بتتحسب منه؛ البصمات أعمدة لوحدها (`formula_hash`, `decision_hash`) فما اتغيرتش.

| الجدول.العمود | العميل بييجي من |
| --- | --- |
| `production_orders.snapshot`, `production_batches.snapshot`, `formula_cost_approvals.material_prices`, `formula_publications.details/decision`, `lab_trials.notes` | `tenant_id` في الصف |
| `sanad_outbox.payload` | `sanad_devices.tenant_id` |
| `lab_measurements.note` | `lab_trials.tenant_id` |
| `formula_process_steps.note` | `formulas.tenant_id` عن طريق النسخة |

**ترحيل الصفوف الموجودة:** الـ migration `2026_12_09_200000_encrypt_stored_formulation_copies` (و`crypto:encrypt-stored-copies [--dry-run] [--tenant=] [--open]`) بتستدعي `RewriteStoredCopiesAction`: idempotent، كل قيمة بتتفحص في الذاكرة (seal ثم open = الأصل) قبل الكتابة، كله في transaction واحدة، ومحارس الجدول (append-only، السجل المقفول) بتتوقف جوه الـ transaction دي بس للجدول المعني وبترجع (`alter table ... disable/enable trigger user`)، والكتابة بالـ query builder فمفيش سجل تدقيق ولا تغيير `updated_at`. من غير `APP_MASTER_KEY` ومعاها صفوف بتقف برسالة مترجمة وما بتغيّرش حاجة؛ قاعدة فاضية ما بتحتاجش مفتاح. `down()` بتفك كل القيم بنفس المفتاح.

**لسه صريح:** أعمدة الأرقام (حرارة/سرعة/مدة خطوات العملية، `lab_trials.batch_size`، `lab_measurements.value`)، `production_batch_lines`/`production_batch_checks` و`production_batch_cost_snapshots`: محتاجين تغيير نوع العمود وSQL بيقرا منهم (تتبع اللوط والتكلفة).

## مفتاح ناقص = خطأ مترجم، مش plaintext
- مفيش `APP_MASTER_KEY`، أو مش 32 بايت، أو مش هو اللي لفّ مفتاح العميل ⇒ `CompositionCryptoException` برسالة من `lang/{ar,en}/exceptions.php` (`crypto_*`) عند القراءة والكتابة. الحفظ بيفشل والـ transaction بتتلغي. **ما فيش fallback للـ plaintext أبدًا.**
- قيمة متخزنة مش مشفرة (حد كتب في القاعدة مباشرة) بتترفض بـ `crypto_not_encrypted` (وتخلي `verifyHash()` يرجع false). الاستثناء الوحيد `CRYPTO_ALLOW_LEGACY_PLAINTEXT=true` في نافذة الترحيل تحت.
- قيمة اتغيّرت بتات منها، أو من عميل/عمود تاني ⇒ `crypto_decrypt_failed` (Poly1305). `FormulaVersion::verifyHash()` بترجع `false` في الحالتين، فالتوقيع/الاعتماد بيترفض زي أي تلاعب في المحتوى.
- سجل التدقيق (`audit_log`) بيسجل الـ attributes المخزنة، يعني **نص مشفر** مش النسب.

## تشغيل أول مرة (قاعدة فيها بيانات قديمة)
1. ولّد مفتاح: `php artisan crypto:generate-master-key` وحطه في بيئة السيرفر كـ `APP_MASTER_KEY` (مش في الريبو). **احتفظ بنسخة منه في مكان منفصل عن نسخ القاعدة: من غيره التركيبات لا تتفتح أبدًا.**
2. وضع الصيانة: `php artisan down`.
3. `php artisan migrate` (بيحوّل الأعمدة لنص ويضيف `tenants.wrapped_data_key`، وبيعدّل حارس النسخ المعتمدة).
4. لو في صفوف قديمة: ضيف `CRYPTO_ALLOW_LEGACY_PLAINTEXT=true` مؤقتًا (عشان تتقرا لحد الترحيل)، وبعدين:
   - `php artisan crypto:encrypt-compositions --dry-run` ← بيتحقق من كل نسخة: بصمة النسخة المسجلة لازم تطابق محتواها الصريح، ويعمل تشفير/فك تجريبي. مبيكتبش حاجة (ولا حتى مفتاح العميل).
   - `php artisan crypto:encrypt-compositions` ← بيشفّر نسخة نسخة داخل transaction، وبعد كل نسخة بيعيد حساب البصمة من الصفوف المفكوكة ويقارنها بالبصمة المسجلة **وبالبصمة قبل التشفير**؛ لو اختلفت بيلغي النسخة دي. نسخة بصمتها مش مطابقة لمحتواها قبل التشفير بتتساب زي ما هي وتتبلّغ (الأمر بيرجع فشل). ممكن يتعاد (idempotent) و`--tenant=<id>` لعميل واحد.
   - شيل `CRYPTO_ALLOW_LEGACY_PLAINTEXT` وارجع `php artisan up`.
5. النسخ المعتمدة محمية بتريجر في القاعدة. الأمر بيشفّر سطورها في مكانها من غير ما يكسر الحماية: التريجر بيسمح بتحديث واحد بس لو الـ transaction ضابطة `fl.reencrypt = on` ومفيش حاجة اتغيّرت غير الأعمدة المشفرة (`line_no`, `is_qs`, `phase` لازم تفضل زي ما هي). الأمر بيقفل الاستثناء ده بعد التحديث مباشرة.

## تدوير المفتاح الرئيسي (re-wrap)
المفتاح الرئيسي بيتبدل من غير ما نلمس أي صف مشفر (بنلف مفاتيح العملاء بس).
1. ولّد مفتاح جديد. في البيئة: `APP_MASTER_KEY=<الجديد>` و`APP_MASTER_KEY_PREVIOUS=<القديم>` (ممكن أكتر من واحد مفصولين بفاصلة).
2. `php artisan crypto:rewrap-tenant-keys --dry-run` ثم بدون `--dry-run`. بيفتح كل مفتاح عميل بالمفتاح اللي لفّه ويلفّه بالحالي، ويتأكد إنه بيتفتح لنفس المفتاح قبل ما يكتب. كله في transaction واحدة: لو مفتاح واحد ما اتفتحش، ولا واحد اتغيّر. بيتعاد من غير ضرر.
3. بعد ما كل العملاء على الحالي شيل `APP_MASTER_KEY_PREVIOUS` وأتلف المفتاح القديم.
- لو مفتاح عميل متلفوف بمفتاح مش مضبوط ⇒ `crypto_master_key_unknown`.
- **ما اتعملش** تدوير مفتاح بيانات العميل نفسه (إعادة تشفير كل الصفوف): ده أمر منفصل لو اتسرّب مفتاح بيانات عميل (HUMAN-TODO).

## مذكرة التهديدات (threat model)
**بيحمي من:**
- تسرّب dump أو نسخة احتياطية من قاعدة البيانات (أو قراءة الـ disk) من غير متغيرات بيئة السيرفر: السطور بتبان `enc:v1:...` ومش بتكشف الخامة ولا النسبة ولا حرارة الإضافة. وسجل التدقيق كمان نص مشفر.
- مستخدم قاعدة بيانات أو DBA بقراءة بس.
- تعديل خفي لقيمة مشفرة (بتتكشف: AEAD + بصمة النسخة).
- تبديل قيمة بين عميلين أو أعمدة (الـ AAD).
- عزل العملاء: مفتاح كل عميل مختلف، فخرق مفتاح عميل لا يفتح التانيين (بشرط المفتاح الرئيسي ما اتسرّبش).

**ما بيحميش من:**
- مهاجم عنده تنفيذ كود على سيرفر التطبيق (بيقرا `APP_MASTER_KEY` من البيئة/الذاكرة ويفتح كل شيء)، أو سرقة المفتاح الرئيسي مع القاعدة. المفتاح الرئيسي في env مش في KMS/HSM (HUMAN-TODO).
- ثغرة في التطبيق نفسه (SQL injection أو IDOR): التطبيق بيفك التشفير لأي مستخدم مسموح له؛ التشفير مش بديل عن RBAC (U-01/U-07).
- مستخدم مصرّح له شايف التركيبة وبيطبعها/يصدّرها/يصوّرها (ده مجال U-03 و U-07).
- **أماكن تانية بتحتفظ بنسخة صريحة من التركيبة ولسه ما اتشفّرتش (فجوة معروفة، مهمة):**
  - `production_orders.snapshot` و`production_batches.snapshot` (jsonb فيه الخامات والنسب وقت الاعتماد/التنفيذ) و`production_batch_lines` (كميات مخططة/موزونة، `trade_material_id`).
  - `formula_process_steps` (نص خطوات التصنيع)، `lab_trials`/`lab_measurements`/`tested_value_marks` (قياسات مربوطة بنسخة وخامة)، `formulas.unit_cost`، `formula_cost_approvals`/`formula_publications` (تفاصيل التكلفة)، `sanad_outbox` (حمولة الإرسال لـ Sanad، ممكن تشيل BOM؛ ما فحصتهاش)، وقوالب `formula_templates` (مكتبة مش لعميل).
  - بيانات الخامات (`trade_materials`, أسعار، مصادر) واضحة لأنها كتالوج مش تركيبة، لكن عدد وتنوع خامات عميل بيبان (بدون ربطها بتركيبة).
  - ملفات التصدير/الطباعة والـ logs ونسخ المتصفح والـ Electron الأوفلاين (محتاج قرار تشفير محلي).
- الميتاداتا الواضحة: أسماء التركيبات وأنواعها وعدد أسطرها وأي سطر q.s. وأسماء المراحل وعدد النسخ ومن عمل إيه ومتى.

**المحرك**: ما بيشوفش مفاتيح ولا نص مشفر؛ الخدمات بتفك التشفير عبر الـ model وتبعت قيم صريحة للمحرك زي الأول. التدفق الحتمي والـ hashes ما اتغيرتش.
