# تطبيق أندرويد (Capacitor) — S-10

> الكود: `apps/mobile`. الدليل: `orchestration/evidence/S-10/`. الحالة: **partial** — البنية والإعداد والاختبارات جاهزة، **ومفيش APK اتبنى**
> (Android SDK ومستودع Google Maven مقفولين من البيئة دي، شوف "اللي ما اتعملش").

## القرار
الموبايل **قشرة رفيعة**: WebView بتفتح نفس تطبيق الويب (Laravel + Inertia + Taif Kit) من سيرفر بنحدده. مفيش منطق أعمال ولا تسعير ولا نسخة من الشاشات على الجهاز،
فالأرقام هي أرقام المحرك على السيرفر بالظبط، والصلاحيات (U-07) والـ consent بتاع المساعد ما بتتغيرش. أي حاجة تجارية أو مخزون = Sanad عن طريق السيرفر زي الويب.

- **مرحلة القراءة بس:** قايمة التركيبات + تفصيلة تركيبة، أوامر الإنتاج المعتمدة، وورقة الوزن (الشاشة الموجودة من المرحلة Q، شكل الموبايل بتاعها).
  مفيش شاشة جديدة ولا رابط في السايدبار. الكتابة (الوزن الفعلي، الانحرافات) متاحة بنفس شاشات الويب لأنها نفس الصفحات، لكن S-10 ما بيضيفش أي مسار كتابة.
- **أوفلاين:** مفيش كاش للبيانات ولا قاعدة على الموبايل (ده شغل `apps/desktop`). لو السيرفر مش متاح، Capacitor بيعرض صفحة محلية `offline.html`
  (`server.errorPath`) فيها زرار إعادة المحاولة. نصوصها في `apps/mobile/lang/{ar,en}.json` (والصفحة بتتولد من `src/offline-page.ts`).
  الصفحة HTML ثابتة بذاتها لأن الشبكة هي اللي فشلت (مينفعش تحمّل Taif Kit)؛ بتتبع وضع النظام فاتح/داكن وRTL وsafe-area.

## الإعداد (`FL_SERVER_URL`)
| متغير | معناه |
| --- | --- |
| `FL_SERVER_URL` | رابط السيرفر. **إلزامي** وبيتقرا وقت الـ sync بس. |
| `FL_APP_ID` | اختياري. الافتراضي `app.formulalab.mobile.dev` (معرّف تطوير، مش قرار منتج). |

قواعد الرابط (`src/server-url.ts`، متغطية بـ Vitest):
- `https` إلزامي. `http` مسموح بس لـ `localhost` و`127.0.0.1` و`[::1]` و`10.0.2.2` (اسم الـ emulator لجهاز المطوّر). أي host تاني بـ http = رفض.
- ممنوع user:password أو query أو fragment في الرابط (عشان مفيش توكن يتخبّى جوه الـ APK). مفيش أسرار في الـ bundle: مفاتيح التوقيع بره الـ repo (`.gitignore` بيستبعد `*.keystore|*.jks`).
- `server.allowNavigation` = host السيرفر بس؛ `allowMixedContent=false`؛ `webContentsDebuggingEnabled=false`؛ `cleartext` بيتفعّل بس لرابط http محلي.
- `appendUserAgent: FormulaLabMobile/0.1` عشان لوج السيرفر يفرّق القشرة من المتصفح (من غير تغيير سلوك).

## تعديلات الويب للموبايل (Taif Kit فقط)
- `<meta viewport ... viewport-fit=cover>` في `resources/views/app.blade.php` عشان insets الـ notch وشريط الإيماءات توصل للصفحة. الـ shell بتاع الكيت 100dvh؛ وعلى أندرويد 15+ (edge-to-edge) الـ insets بتتعالج بـ `android.adjustMarginsForEdgeToEdge: 'auto'` في إعداد Capacitor (من غير CSS إضافي). **ما اتجرّبش على جهاز.**
- باقي الشاشات بتفضل زي ما هي؛ اختبار 390px (تحت) هو اللي بيثبت إنها مناسبة: من غير scroll أفقي وكل عنصر تفاعلي ≥ 44px.

## الخطوات
```bash
# 1) الاعتماديات (من جذر الـ repo)
pnpm install
# 2) ولّد www (صفحة الأوفلاين) وزامن مشروع أندرويد
FL_SERVER_URL=https://formula.example.com pnpm --filter @fl/mobile sync
# 3) أول مرة بس (المشروع متولّد ومتعمله commit في apps/mobile/android):
FL_SERVER_URL=... pnpm --filter @fl/mobile android:add
# 4) بناء debug (محتاج Android SDK + JDK 21 + Gradle؛ ANDROID_HOME مظبوط)
cd apps/mobile/android && ./gradlew assembleDebug        # -> app/build/outputs/apk/debug/app-debug.apk
# 5) emulator على سيرفر الجهاز: FL_SERVER_URL=http://10.0.2.2:8000
```
بيئة التطوير المحلي: السيرفر `php artisan serve --host 0.0.0.0`، والـ emulator بيشوفه على `http://10.0.2.2:<port>`.

## التوقيع والنشر (إجراءات المالك، مش اتعمل)
1. حساب Google Play Console (رسم تسجيل لمرة واحدة).
2. مفتاح التوقيع (keystore) يتولّد عندك ويتحفظ بره الـ repo؛ ويفضّل Play App Signing. `signingConfigs.release` بيتحط في `android/app/build.gradle` بمتغيرات بيئة وقت البناء (مش في الملف).
3. معرّف التطبيق النهائي (`FL_APP_ID`، مثلاً `com.<شركتك>.formulalab`) — مايتغيّرش بعد النشر.
4. رابط سياسة الخصوصية (Play بتطلبه) وقسم Data safety.
5. رابط السيرفر الإنتاجي (`FL_SERVER_URL`، https).
6. بيانات صفحة المتجر: اسم، وصف، لقطات شاشة، أيقونة 512px، تصنيف، بلد النشر.
كلها مسجّلة في `orchestration/HUMAN-TODO.md` تحت S-10.

## اللي ما اتعملش
- **APK ما اتبناش ولا اتشغّل.** `gradle assembleDebug` بيفشل لأن `dl.google.com` (Android Gradle Plugin ومستودع Google Maven) مقفول من الـ proxy (403)، ومفيش Android SDK على الجهاز. النتيجة الفعلية في `orchestration/evidence/S-10/gradle-assembleDebug.txt`. لحد ما يتبني ويتجرّب على emulator/جهاز، المهمة partial.
- **ما اتجرّبش على WebView أندرويد حقيقي:** اختبار الـ 390px بـ Chromium (Playwright، touch + isMobile). الفروق المحتملة (خط، insets فعلية، `errorPath`) لازم تتراجع على جهاز.
- أيقونة وsplash مخصّصين (الافتراضي أيقونة Capacitor)، وأذونات/Network Security Config إنتاجية، وiOS: برّه النطاق.
