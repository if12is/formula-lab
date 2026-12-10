# إصدار تطبيق الديسكتوب والأندرويد (Runbook)

> الحالة: الـ pipeline مكتوب ومتفحّص (`actionlint` + اختبارات)، **لسه ماتشغّلش على GitHub**. أول تشغيل حقيقي هو الاختبار الفعلي.

## قاعدة الـ tags (مهم)
| Tag | بيشغّل | إيه |
| --- | --- | --- |
| `app-vX.Y.Z` | `.github/workflows/release.yml` | تطبيق الديسكتوب (Windows / Linux / macOS) + أندرويد، ويطلّع GitHub Release |
| `vX.Y.Z` | `.github/workflows/deploy.yml` | السيرفر (الـ images + الموافقة على production) |

الاتنين ما بيتداخلوش (`v*` مش بيطابق `app-v*`). أي علامة `-` في الإصدار (`app-v1.5.0-rc.1`) بتخلّي الـ Release «pre-release».

## إزاي تطلّع إصدار
1. اتأكد إن `main` أخضر (الـ workflow بيشغّل `ci.yml` كله الأول؛ مفيش إصدار من commit أحمر).
2. `git tag app-v1.4.2 && git push origin app-v1.4.2`. الـ workflow بياخد الإصدار من الـ tag: `apps/desktop/package.json` بيتظبط في الـ CI بس، وأندرويد `versionName=1.4.2` و`versionCode=1004002` (القاعدة في `apps/mobile/scripts/android-version.mjs`).
3. الـ jobs: `verify` ثم بناء الديسكتوب على 3 أنظمة، وAPK/AAB على Ubuntu، ثم `release`: بيعمل GitHub Release فيه المثبّتات و`latest*.yml` وملفات `stable-<نظام>-<معمارية>.json` (دي اللي التطبيق بيقراها) و`SHA256SUMS.txt` وملاحظات الإصدار تلقائي.
4. تجربة من غير نشر: **Actions > Release > Run workflow**، اكتب الإصدار. من غير «publish» بتطلع ملفات الـ run بس؛ ومعاها «publish» بيتعمل **Draft** تراجعه وتنشره بإيدك.
5. متغيّر المستودع `FL_SERVER_URL` (رابط https للسيرفر) لازم يتحط قبل بناء أندرويد (التطبيق WebView فوق السيرفر).

## إزاي التطبيق بيلاقي التحديث
- الإعداد في `apps/desktop/db/update-config.json`: الـ feed = `https://github.com/if12is/formula-lab/releases/latest/download`، القناة `stable`، **من غير فحص تلقائي** (`intervalSeconds: null`).
- من شاشة «التحديثات»: المستخدم يدوس «افحص»؛ **من غير إذن الشبكة مفيش ولا طلب**. التطبيق بيقرا `stable-<platform>-<arch>.json` ويرفض: إصدار أقدم (no downgrade)، قناة غلط، رابط مش https (وكل تحويل GitHub بيتراجع https بس).
- التنزيل بيتحقق من sha512 والحجم قبل ما أي مُركّب يشوف الملف. التركيب بيحتاج: الاعتراف بتحذير الـ outbox غير المبعوت، ونسخة احتياطية من قاعدة البيانات لو الإصدار ممكن يغيّر المخطط.
- التطبيق (الخدمة `UpdateService`) هو آلية التحديث الوحيدة؛ **`electron-updater` مش مستخدم** (كان هيبقى تنزيل تاني وتحقق تاني). `latest*.yml` بيتنشر كمان لأي أداة بتقراه.
- Windows: التركيب بيشتغل بعد قفل التطبيق (`/S` صامت، per-user من غير UAC). Linux: AppImage بيتبدل. **macOS: ما بيتحدّثش لوحده** (غير موقّع)؛ الـ dmg المتحقق منه بيتحفظ في مجلد `updates` والمستخدم يفتحه بإيده.

## إيه اللي غير موقّع لحد ما المالك يوفّر شهادات
| المنصة | الحالة | هتحتاج |
| --- | --- | --- |
| Windows | **غير موقّع** (SmartScreen هيحذّر) | شهادة Authenticode `.pfx` → أسرار `WIN_CSC_LINK` (base64 أو رابط) و`WIN_CSC_KEY_PASSWORD`. أول ما تتحط، البناء بيوقّع لوحده |
| macOS | غير موقّع وغير notarized | Apple Developer ID + notarization (ومن غيره مفيش تحديث تلقائي) |
| Android | لو الأسرار ناقصة: APK موقّع debug باسم `*-unsigned-debug.apk` ومفيش AAB | `ANDROID_KEYSTORE_BASE64` (`base64 -w0 release.keystore`) و`ANDROID_KEYSTORE_PASSWORD` و`ANDROID_KEY_ALIAS` و`ANDROID_KEY_PASSWORD` |
ما فيش مفتاح أو شهادة في الـ repo أبدًا؛ كلها أسرار GitHub (Settings > Secrets and variables > Actions).

## Rollback
- التطبيق نفسه **ما بينزّلش لإصدار أقدم** (قاعدة no-downgrade)، فالتراجع = إصدار جديد برقم أعلى فيه الكود القديم (`app-v1.4.3` من commit الإصدار السليم).
- لو الإصدار المعيب لسه ما انتشرش: امسح الـ Release (أو حوّله Draft) فـ `releases/latest` يرجع للي قبله، وامسح الـ tag. اللي حدّث بالفعل بيفضل عليه لحد الإصدار الأعلى.
- قاعدة البيانات المحلية: قبل أي تركيب بيتاخد `formula-lab.sqlite.pre-update-<من>-to-<إلى>.bak` جنب الملف.
- السيرفر له rollback منفصل (`orchestration/context/deployment-runbook.md`).

## تحقق محلي
`pnpm --filter @fl/desktop package --linux dir` (بيجرّب التحزيم من غير مثبّت) · `pnpm test` · `pnpm typecheck`. Gradle/أندرويد ما اتجرّبش محليًا (مفيش Android SDK)؛ أول تشغيل في CI هو التجربة.
