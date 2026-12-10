# تطبيق سطح المكتب الأوفلاين (D-08 + S-09)

> الكود: `apps/desktop` (Electron) + `apps/api/app/{Support,Actions,Services}/Desktop` + `php artisan desktop:export`.
> الدليل: `orchestration/evidence/S-09-D-08/`. الحالة: **شريحة أولى شغالة**، مش منتج مكتمل (آخر الملف: اللي ناقص).

## القرار وليه
**Inertia محتاجة Laravel شغّال**، فنسخة أوفلاين من نفس الشاشات معناها سيرفر PHP + PostgreSQL على جهاز العميل. رفضناه (تثبيت تقيل، صيانة قاعدتين، سطح هجوم محلي).
اللي اتعمل: **Electron + SQLite محلي + API محلي صغير في الـ main process** (`LocalApi`) والشاشات Vue + Taif Kit بتكلمه بـ IPC. المحرك `@fl/engine` بيتجمّع كما هو، فنفس الأرقام ونفس `outputHash`.

- `node:sqlite` المدمج (Node 22 / Electron 45 = Node 24): مفيش native rebuild ولا مكتبة تتكسر مع إصدار Electron.
- التطبيق **مش بيكلم الإنترنت بنفسه**. المزامنة بملفات بتختارها انت (استيراد لقطة + تصدير دفعة تغييرات + استيراد رد السيرفر). مفيش `fetch` خارجي: الـ main بيلغي أي طلب مش `file:` (`onBeforeRequest`) وCSP فيها `connect-src 'none'`.
- أمان الـ renderer: `contextIsolation` + `sandbox` + `nodeIntegration=false`، والـ preload بيكشف `window.fl.call(channel, payload)` بقايمة قنوات بيضاء (`src/electron/channels.ts`).

## المجموعة المعكوسة (mirror)
تعريف واحد: `apps/desktop/db/mirror-schema.json` (8 جداول، أعمدة، `mutable`، و`excluded` بسبب كل عمود/جدول مستبعد).
- **اختبار drift بالاتجاهين:** PHP (`MirrorSchemaDriftTest`) بيقارن الـ JSON بجداول PostgreSQL الحقيقية (الأسماء والأنواع وقابلية null) وبيفشل لو أي طرف اتغير؛ vitest (`mirror-schema.test.ts`) بيقارن الـ DDL المتولّد بـ`PRAGMA table_info` في SQLite.
- الأنواع: كل الأعداد الصحيحة الكبيرة والعشرية بتتخزن/تتنقل **نص** (مفيش float). UUIDs نص. JSON نص canonical.
- المبدأ: اللي المحرك والتكلفة محتاجينه أوفلاين بس. الباقي (موردين، مشتريات، مخزون، عملاء، فواتير) = Sanad ومش معكوس.

## اللقطة (snapshot) والسحب
- `php artisan desktop:export --tenant=<id> --out=<file>`: ملف JSON بصلاحيات 0600، **مبيتكتبش فوق ملف موجود**، وبيسجّل notice.
- `version` لكل سجل = SHA-256 من JSON canonical للأعمدة المعكوسة (الأعداد الصحيحة كنص). نفس الخوارزمية في PHP وTS ومثبّتة بـ golden vectors (`tests/fixtures/record-version.json`).
- `snapshot_id` = SHA-256 من أسطر `table:id:version` مرتبة. التطبيق بيتحقق منه قبل التطبيق (`verifySnapshot`) ويرفض لقطة ناقصة أو معدّلة.
- **سحب كامل** كل مرة (مفيش incremental في الشريحة دي).
- السحب بيحافظ على التعديلات المحلية المعلّقة ويرفع **conflict** لو السيرفر غيّر نفس السجل، ويمسح اللي السيرفر شاله، ويشغّل `foreign_key_check`.
- النسخة المعتمدة **ما بتتعدّلش**: triggers في SQLite بتمنع التعديل (تتجاوز بس أثناء السحب عبر `sync_meta.pulling='1'`). التعديل = نسخة draft جديدة بسبب.

## الـ outbox والـ idempotency
- كل تغيير محلي بيتسجّل في `outbox` مع `base_version` (نسخة السجل وقت ما اتسحب) والتغييرات المعلّقة على نفس السجل بتتدمج (coalesce).
- **مفتاح الـ idempotency حتمي:** مشتق من `device_id` + الجدول + id + `base_version` + hash التغيير. إعادة تصدير نفس الدفعة بتطلع بنفس المفاتيح، والسيرفر لازم يرجّع نفس النتيجة لو شافها قبل كده.
- `buildPushBatch` بيطلّع ملف دفعة؛ رد السيرفر (`applied` / `conflict` / `rejected` لكل مفتاح) بيتستورد بـ`applyPushResults`.
- **الاستقبال على السيرفر اتبنى في V-07** (`POST /api/sync/push` و`GET /api/sync/pull`، العقد في قسم «عقد المزامنة» تحت). `ReferenceServer` في الاختبارات لسه موجود كنموذج سريع لنفس العقد.

## قواعد التعارض
1. تعارض = السيرفر على نسخة غير `base_version` للسجل المعدّل محليًا (بيتكشف في الـ push وفي الـ pull).
2. **ما بيتحلّش لوحده أبدًا.** شاشة «التعارضات» بتعرض قيمة المحلي والسيرفر جنب بعض، والمستخدم بيختار `keep_server` (بيرمي التعديل المحلي) أو `keep_local` (بيعيد تأسيسه على نسخة السيرفر وبيتبعت تاني).
3. السجل المتعارض ما بيتبعتش لحد ما يتحل. التعارضات المفتوحة معروضة في النظرة العامة.

## الحساب أوفلاين
- `offlineCostReport` بيبني نفس مدخلات `CostReportEngineService` (أسعار الخامات، أسعار الصرف العامة بس، آخر سعر في أو قبل تاريخ العرض) ويستدعي `buildCostReport`. **اختبار parity:** `DesktopLicenseParityTest`/`DesktopExportTest` بيثبت إن `outputHash` على الديسكتوب = السيرفر لنفس البيانات.
- لو سعر ناقص ⇒ `missing[]` ويقف (مش صفر). ورقة الوزن (`weighingSheet`) **بتطلب دقة الميزان** كمدخل، مفيش افتراض.
- التركيبات: عرض، إنشاء، نسخة draft جديدة، استبدال سطور الـ draft، إضافة سعر. التحقق (مجموع النسب، q.s. واحد بس…) بيرجع كود مترجم.
- T-04: نفس corpus المحرك اتشغّل جوه Electron (main = Node 24/V8، renderer = Chromium من غير Node) وHiGHS WASM في الـ main، والـ digests = `corpus.hashes.json` (`tests/electron-determinism.test.ts`).

## الترخيص أوفلاين
- ملف `.lic` موقّع Ed25519. **المفتاح العام بس** على الجهاز (`db/license-public-key.txt` — **فاضي عمدًا لحد ما صاحب المشروع يحط مفتاحه**). التحقق بـ`node:crypto` على بايتات الـ payload بالظبط.
- نفس الحالات ونفس الترتيب بتاع `LicenseVerifier` في PHP. **اختبار cross-language:** fixtures من `php artisan license:issue` بمفتاح مؤقت + توليد حي، والنتائج متطابقة (`DesktopLicenseParityTest` و`license.test.ts`). المفتاح الخاص المؤقت ما اتحطش في الريبو.
- claim العميل بيتقارن بـ**اسم** العميل (tenant name) زي PHP. من غير مفتاح عام مضبوط، الحالة «غير مضبوط» مش «سارٍ».
- **مفيش سياسة تقييد**: التطبيق بيعرض حالة الترخيص بس، وما بيمنعش ميزة بسببه (قرار مفتوح).

## اللي ناقص (مكتوب بصراحة)
- **التركيبة plaintext** في اللقطة وفي ملف SQLite المحلي (مفيش تشفير محلي) — قرار صاحب المشروع (HUMAN-TODO).
- تصدير اللقطة بيشوف كل تركيبات العميل: **مفيش فحص صلاحية/audit لكل سجل** (مرتبط بـ U-07). الأمر بيسجّل notice بس.
- (اتحل في V-07) endpoint الاستقبال والسحب incremental بقوا موجودين؛ شوف «عقد المزامنة».
- الخطوط ما اتحزمتش (بيستخدم خطوط النظام)، ورسايل المحرك بالإنجليزي (ترجمتها ما اتحزمتش).
- المُحسِّن (الفئات اقتصادي/متوسط/فاخر) ما لهوش شاشة ولا داتا في الشريحة دي (الـ WASM اتثبت في T-04 بس).
- خطوات العمليات (process steps) مش داخلة في hash نسخة التركيبة؛ نوع المنتج نص حر محلي.
- حالة حافة في الـ coalescing (من قراءة الكود، **ما اتجرّبتش**): الإدخال بيفضل `pending` بعد التصدير لحد رد السيرفر، فتعديل بعد التصدير وقبل الرد بيعيد كتابته بمفتاح idempotency جديد (المفتاح مشتق من hash التغيير)، والسيرفر ممكن يكون طبّق القديم. محتاج قرار: قفل الإدخال بعد التصدير (`exported`) قبل الاعتماد على الدمج.
- **مش في الشريحة:** installers وتوقيع الكود (V-06: منطق التحديث اتبنى، المُركّب الفعلي لا، شوف «عقد التحديث»)، موبايل (S-10)، مبدّل لغة (عربي بس).
- مفيش أي اتصال شبكة من التطبيق بدون إذن شبكة صريح من المستخدم (V-07: `transport.ts` بيرفض لو الإذن مش مدي، والمزامنة التلقائية متقفلة افتراضيًا).

## عقد المزامنة (V-07)

**النطاق:** الجداول القابلة للتعديل في الـ mirror بس (`formulas` و`formula_versions` و`formula_lines` و`prices`). جداول المرجع (`tenants`, `sources`, `trade_materials`, `exchange_rates`) بتنزل بالسحب فقط وأي push عليها بيترفض. كل تغيير بيتطبق عن طريق نفس الـ services اللي الويب بيستخدمها (`FormulaService`, `FormulaVersionService`, `PriceService`)، مش كتابة مباشرة.

### التوثيق
- `Authorization: Licence <محتوى ملف .lic بـ base64>` + `X-Device-Id: <المعرّف>`. الترخيص الموقّع (U-09) هو الهوية؛ مفيش نظام auth جديد. السيرفر بيتحقق من التوقيع بنفس الـ verifier، وبيلاقي العميل **بالاسم** اللي في الترخيص (صفر أو أكتر من عميل بنفس الاسم = 403)، ويشترط ميزة `formulas`، ولو الترخيص مربوط بجهاز لازم المعرّف يطابق.
- الترخيص **سر حامل (bearer)** من غير توقيع للطلب: لازم HTTPS. مفيش rate limit في الشريحة دي.
- السيرفر بيعرف **الجهاز والعميل** مش الشخص (U-01 لسه). أخطاء التوثيق: 401 (ترخيص ناقص/غير صالح)، 400 (`X-Device-Id` ناقص)، 403 (ميزة ناقصة/عميل مش معروف/جهاز مختلف).

### `POST /api/sync/push`
الطلب (JSON): `{ device_id, tenant_id, batch_key?, items: [{ idempotency_key, table, record_id, op: upsert|delete, payload|null, base_version|null }] }`. `device_id` و`tenant_id` لازم يطابقوا الترخيص. الحد الأقصى للدفعة في `config/sync.php` (`max_batch_items`، افتراض تشغيلي).

الرد: `{ results: [...] }` بنفس ترتيب الـ items. كل نتيجة:

| status | معناها | حقول إضافية |
| --- | --- | --- |
| `applied` | اتطبق مرة واحدة | `server_version` (توكن السجل بعد التطبيق) |
| `duplicate` | المفتاح اتجاوب قبل كده، **مفيش حاجة اتطبقت تاني** | `original_status` + نفس حقول الرد الأصلي (`server_version` / `server_row` / `reason`) + `conflict_id` لو كان تعارض |
| `conflict` | السيرفر اتحرك بعد `base_version` أو فيه تعارض بيانات | `reason`, `message`, `server_row`, `server_version`, `conflict_id` |
| `rejected` | مخالف لقاعدة | `reason`, `message` |

- **الـ idempotency:** المفتاح = SHA-256 لـ `{device, table, record, op, base, payload}` (الأعداد كنص). السيرفر بيحفظ كل مفتاح مع رده في `sync_entries` (فريد لكل عميل)؛ إعادة نفس المفتاح بترجّع `duplicate` بنفس الرد الأصلي. بيتحقق إن المفتاح يطابق المحتوى (`key_mismatch` لو لأ). المفتاح مثبّت بـ golden vector مشترك بين PHP وTS.
- **الوحدة الذرية (group):** تركيبة بنسخها وسطورها، أو نسخة بسطورها، أو سعر. الوحدة بتتطبق كلها أو ولا حاجة (savepoint)، والعميل بيبعتها كاملة في نفس الدفعة. دفعة فيها وحدات ناجحة ووحدات فاشلة **جزئية طبيعية**: كل وحدة بتتجاوب لوحدها.
- **أسباب التعارض:** `base_version_mismatch`, `server_deleted`, `already_exists_different`, `code_taken` (كود تركيبة مستخدم), `version_number_taken`. **أسباب الرفض:** `table_not_syncable`, `operation_not_allowed`, `payload_invalid`, `key_mismatch`, `tenant_mismatch`, `immutable_on_server`, `status_not_allowed`, `hash_mismatch`, `unknown_reference`, `incomplete_group`, `parent_missing`, `price_unit_mismatch`, `domain_rule`, `group_rejected`.
- **اللي السيرفر بيقبله:** إنشاء تركيبة جديدة، نسخة draft جديدة بسطورها (الرقم والـ hash بيتحققوا), سعر جديد. تعديل سجل موجود لـ base قديم = `conflict`؛ لو الـ base حديث = `rejected/immutable_on_server` (السيرفر **ما بيعدّلش سجل في مكانه**: التعديل نسخة جديدة). الحذف مرفوض. نسخة `approved` من جهاز مرفوضة (الاعتماد على السيرفر).

### `GET /api/sync/pull?since=<رقم>`
- `since` رقم آخر تغيير الجهاز طبّقه (0 = كل حاجة؛ مفيش لقطة مطلوبة للبداية). لو أكبر من آخر رقم عند السيرفر (باك أب أقدم) = 409 والجهاز يبدأ من لقطة جديدة.
- الرد: `{ since, cursor, has_more, schema_version, changes: [{ seq, table, record_id, op, row?, version? }], resolutions: [...] }`. بيرجع آخر تغيير لكل سجل في الصفحة، مقروء **كما هو الآن**، بتوكنه؛ سجل مش موجود = `delete`. الصفحة بحد `pull_page_size` (افتراض تشغيلي)؛ الجهاز يكمل بـ `since=cursor` لحد `has_more=false`.
- مصدر التغييرات: جدول `sync_changes` بتكتبه triggers على الجداول الثمانية (أي مسار كتابة بيدخل، مش الـ services بس)، فيه (جدول، سجل، عملية) من غير قيم. التغيير مش بيتسلّم إلا بعد ما transaction بتاعته تخلص (`txid` أقل من أقدم transaction مفتوحة) فجهاز بيكمل من الـ cursor مبيفوتوش عليه تغيير. **ده مقروء من تصميم PostgreSQL وما اتجرّبش تحت كتابة متزامنة حقيقية.**
- `resolutions`: قرارات الناس على تعارضات **الجهاز ده** بس: `{ seq, conflict_id, decision: keep_server|keep_local|merge, decided_at, idempotency_keys[] }`. الجهاز يقفل مدخلاته: `keep_server` = `superseded`، والباقي = `applied` (أثر القرار على البيانات بيوصل كصفوف عادية في نفس الصفحة).

### التعارضات (السيرفر)
- التعارض بيتحفظ في `sync_conflicts` (append-only): الجانبين (`local_state` و`server_state`)، الجهاز، الوقت. **ما بيتحلّش تلقائيًا أبدًا.**
- شاشة `/sync/conflicts` (Taif Kit + ListFilters + درج side-by-side): `keep_server` (مفيش تغيير بيانات)، `keep_local` (بيتطبق عن طريق نفس الـ services بتخطي مقارنة الـ base بس — قواعد البيانات زي كود فريد والـ hash لسه بتسري، ولو اترفض القرار ما بيتسجلش)، `merge` (الشخص بيكتب قيم الأعمدة المسموحة في `config/sync.php`). **السبب إجباري**، والقرار append-only في `sync_conflict_decisions` وبيتسجل مع المستخدم والوقت.
- رؤية الحقول (U-07): أعمدة التكلفة والنسب المخفية عن الدور بتتفرّغ من الرد (`config sync.hidden_columns`) والدور ده **مبيقدرش يقرر** في التعارض ده.
- حالة التعارض (مفتوح/اتحل) مشتقة من وجود قرار، مش عمود قابل للتعديل.

### التشغيل
- يدوي: `php artisan sync:status [--json] [--log]` (رقم رأس الـ feed، الردود، التعارضات المفتوحة، آخر push لكل جهاز) وزر تحديث الحالة في الشاشة.
- تلقائي (السيرفر): `sync:status --log` بيتجدول **بس** لو `sync.status_log_every_minutes` متحدد؛ الافتراضي `null` (مفيش أساس لرقم) — متسجل في HUMAN-TODO.
- تلقائي (الجهاز): `src/sync/auto-sync.ts` (منطق التايمر من غير تايمر خاص بيه). **متقفل افتراضيًا**، وبيحتاج `enabled: true` **و**`intervalSeconds` رقم موجب في `db/sync-config.json` (الافتراضي `null`)، ومبيشتغلش من غير إذن الشبكة، ومفيش دورتين فوق بعض. الدورة (`runner.ts`): push لكل الوحدات المعلّقة → pull لكل الصفحات → تسوية القرارات.

### حدود معروفة (V-07)
- **السيرفر لا يعدّل في المكان** (قرار مفتوح في HUMAN-TODO): تعديل تركيبة/سعر موجود من الجهاز بيطلع تعارض أو رفض، مش تعديل. المدعوم إنشاءات بس.
- شاشات الويب single-tenant (عميل «Default») لحد U-01؛ الـ API بيعزل العملاء بالترخيص.
- `sync_changes`: احتفاظ 90 يوم (`sync.retention_days`، قرار المالك 2026-12-07) بالأمر `sync:prune` المتجدول يوميًا 03:15: بيمسح المؤشرات الأقدم من 90 يوم اللي مؤشر أحدث لنفس السجل بيحل محلها وقرارات التعارض القديمة، ويسيب آخر مؤشر لكل سجل (عشان `since=0` والجهاز المتأخر ما يخسروش حاجة؛ السيرفر مش بيتتبع cursor كل جهاز). الترخيص بيشيل `tenant_id` ثابت والسيرفر بيلاقي العميل بيه؛ الترخيص القديم باسم العميل بس لسه شغال (مهجور، بيتسجل تحذير). المصدر الأول للمزامنة من الجهاز لسه بيستخدم `since=0` (كل الصفوف تتطبق «unchanged»).
- **وصل الـ runner بـ Electron (اتعمل):** `src/sync/service.ts` (`SyncService`) هو الباب الوحيد لزر «زامن الآن» والتايمر التلقائي: دورة واحدة في المرة (لو فيه دورة شغّالة الزر بيرد `sync_running` والتايمر بيتخطّى)، وبيسجّل آخر نتيجة/خطأ للشاشة، وكل الشبكة من `NetworkPermission` (مقفول عند كل تشغيل، مفتاح واحد مشترك مع التحديثات في `NetworkSwitch.vue`). القنوات: `syncStatus` و`syncNow` و`networkSet`، وحدث `syncChanged` من الـ main بيجدّد العدّادات. عنوان السيرفر `serverUrl` في `db/sync-config.json` (الافتراضي `null`: مفيش عنوان = المزامنة بالملفات بس؛ https أو http على localhost). التايمر التلقائي زي ما هو: `enabled` + `intervalSeconds`. التعارضات بتظهر في كارت المزامنة وعداد الشريط وشاشة «التعارضات» وما بتتحلّش إلا بضغطة. أخطاء المزامنة بتتحوّل لأكواد مترجمة (`sync_licence_rejected`, `sync_unreachable`, `sync_restart_needed`...). اختبارات: `tests/sync-service.test.ts` وPlaywright `tests/electron/sync.spec.ts` (سيرفر وهمي على 127.0.0.1).


### `server_time` (U-09)
كل رد من `POST /api/sync/push` و`GET /api/sync/pull` فيه `server_time`: وقت السيرفر UTC بصيغة `Y-m-dTH:i:sZ` من `Clock` بتاع Laravel (مكان واحد: `App\Support\Sync\SyncServerTime`، مش من المحرك). بعد دورة نجحت كلها الديسكتوب بيستدعي `LocalApi.confirmOnlineTime(server_time)` فعلامة أعلى وقت للترخيص بتبقى وقت السيرفر، وده الطريقة الوحيدة اللي جهاز اتقفل بـ`clock_rolled_back` بيفتح بيها من غير دعم. قيمة ناقصة (سيرفر أقدم) أو بصيغة غلط أو دورة فشلت = ما بيتغيّرش حاجة. **ما بيسامحش ساعة لسه غلط:** لو الساعة لسه متأخرة عن وقت السيرفر بأكتر من 24 ساعة الجهاز يفضل مقفول. الثقة في الوقت = https (الـ transport بيرفض غيره إلا localhost) وإن السيرفر هو اللي بيحكم على الترخيص بنفس الـ Clock.

## عقد التحديث (V-06)

**الكود:** `apps/desktop/src/update/*` (منطق صرف + حقن كل التأثيرات) + توصيل رفيع في `src/electron/main.ts` + شاشة «التحديثات» (`/updates`). الدليل: `orchestration/evidence/V-06/`. **الحالة: partial**: المُركّب والتحزيم والـ workflow اتكتبوا (2026-12-10، قرار المالك: GitHub Releases + توقيع ويندوز لما الشهادة توصل)؛ لسه ماتجرّبش على Release حقيقي.

### الإعداد: `db/update-config.json`
`{ enabled, channel: stable|beta, feedUrl, intervalSeconds }`. `feedUrl` الافتراضي = آخر GitHub Release (`https://github.com/if12is/formula-lab/releases/latest/download`)، القناة `stable`، **من غير فترة فحص**؛ أي حاجة ناقصة أو غلط = مقفول. manifest القناة = `<feedUrl>/<channel>-<platform>-<arch>.json` في النسخة المحزومة (`win32-x64`، `linux-x64`، `darwin-x64|arm64`) و`<feedUrl>/<channel>.json` في التشغيل غير المحزوم/الاختبارات. الـ CI بيولّد الملفات دي (`scripts/make-update-manifest.mjs`) وبيرفعها مع المثبّتات في الـ Release. قناة `beta` ما بتتخدمش من `releases/latest` (الـ pre-release مش بيظهر فيه). الاستبدال من `FL_UPDATE_CONFIG` متاح في التشغيل غير المحزوم (dev/test) بس، زي مفتاح الترخيص.

### الـ manifest
`{ version, channel, files: [{ url, sha512, size }], releasedAt, minSupportedVersion, mirrorSchemaVersion? }`. `sha512` = hex صغير لبايتات الملف. `mirrorSchemaVersion` **حقل اختياري** (إضافة على الشكل المطلوب): لو الإصدار بيغيّر مخطط الـ SQLite المحلي لازم يذكره؛ لو مش مذكور التطبيق مش عارف فبياخد نسخة احتياطية احتياطًا.

### القواعد (كل قاعدة ليها اختبار)
1. **لا شبكة من غير إذن:** نفس `NetworkPermission` (`src/network/permission.ts`) اللي ناقل المزامنة بيشترط نظيره: في الذاكرة بس، **مقفول عند كل تشغيل**، ومفتاحه في شاشة التحديثات. من غير الإذن: `network_not_allowed` ومفيش طلب.
2. **https بس** (http مسموح على `localhost`/`127.0.0.1`) للـ feed ولكل `files[].url`؛ وGitHub بيرد بتحويلات لـ CDN، فالـ fetch بيتتبّع التحويلات **بإيده** (`src/update/redirect-fetch.ts`): كل خطوة (حد أقصى 5) بتتراجع بنفس قاعدة https، فمفيش downgrade لـ http بتحويلة.
3. **مقارنة الإصدارات semver** حتمية (`version.ts`): عددي، سلسلة الـ prerelease حسب المواصفة، وbuild metadata بيتجاهل. نص غير semver = رفض.
4. **لا downgrade:** إصدار أقدم = `downgrade_refused`، نفس الإصدار = «على أحدث نسخة»، وmanifest لقناة تانية = `channel_mismatch`.
5. **التحقق قبل أي تركيب:** كل ملف بيتنزّل ويتحقق (الحجم ثم sha512 بمقارنة ثابتة الزمن) **قبل** ما المُركّب يستلم أي ملف؛ أي فشل = ولا ملف بيتخزّن.
6. **قاعدة البيانات:** قبل تركيب إصدار قد يغيّر المخطط تتاخد نسخة `VACUUM INTO` (`<db>.pre-update-<من>-to-<إلى>.bak`، ما بتكتبش فوق نسخة قديمة) وبتشمل الـ outbox. قاعدة أحدث من اللي التطبيق يدعمه (`schema_version`): التركيب بيترفض **و`openDatabase` بيرفض يفتحها** (`schema_newer_than_supported`) والتطبيق بيعرض الرسالة ويقفل. قاعدة أقدم لسه محتاجة migration (مش موجودة، زي الأول).
7. **الـ outbox:** التحديث ما بيلمسش ملف القاعدة، فالمدخلات غير المبعوتة (`pending`) بتفضل. المستخدم بيتحذّر ولازم يأكد قبل التركيب لو العدد > 0 (`outbox_not_empty`).
8. **ما فيش staged rollout ولا إجبار:** `minSupportedVersion` بيتعرض كتحذير بس؛ سياسة الإجبار قرار صاحب المشروع.

### المُركّب (اختيار وحدود)
**آلية واحدة:** `UpdateService` بيفحص وينزّل ويتحقق (إذن الشبكة، no downgrade، sha512، تحذير الـ outbox، النسخة الاحتياطية). **`electron-updater` ما اتضافش** (كان هيبقى تنزيل وتحقق تاني من `latest.yml`)، لكن `electron-builder` (26.18.1) بيحزّم وبيكتب `latest*.yml` للي عايز يقراها. المُركّب `ReleaseInstaller` (`src/update/release-installer.ts`) بياخد الملف المتحقق منه ويطبّقه **لما التطبيق يقفل** (`will-quit`): Windows NSIS per-user بـ`--updated /S --force-run` من غير UAC، Linux بتبديل ملف الـ AppImage، وmacOS/التشغيل غير المحزوم `available = false` (الـ dmg غير موقّع فبيتخزّن في `<userData>/updates/<version>/` ويفتحه المستخدم بإيده). مفيش مُركّب مزيّف: كل تأثير (spawn / استبدال الملف) محقون ومختبر.

### الفحص التلقائي
`UpdateService.autoCheckTick()` + `setInterval` في الـ main **بس لو** `enabled` و`intervalSeconds` رقم موجب؛ وكل دورة بتحتاج إذن الشبكة. الافتراضي مفيش تايمر.

### حدود (V-06)
- الاختبارات بتستخدم feed على localhost بملف fixture وتأثيرات محقونة؛ الـ AppImage اتبنى وتشغّل محزوم هنا (xvfb)، لكن **تركيب التحديث نفسه ما اتجرّبش على Release حقيقي ولا على Windows/macOS**، والـ workflow ماشتغلش على GitHub. Windows/macOS غير موقّعين لحد ما المالك يوفّر الشهادات (`WIN_CSC_LINK`، Developer ID). Runbook: `docs/releasing.md`.
- إذن الشبكة في الذاكرة (مش بيتحفظ)، ومشترك مع ناقل المزامنة (`transport.ts` ما لسه موصّلش في Electron، V-07).
- مفيش تحقق توقيع للـ manifest نفسه (الثقة = https + مصدر الـ feed)؛ التحقق على الملفات بـsha512 اللي في الـ manifest. لو الـ feed اتخترق، الاتنين بيتغيّروا مع بعض؛ توقيع الكود/الـ manifest قرار في HUMAN-TODO.
- الواجهة عربي بس (مفيش ملف en).
