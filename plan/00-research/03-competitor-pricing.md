# Competitor pricing: Formula Studio

Read on 2026-12-04 (public GETs only, no login, no POST).
Bottom line: plan names, structure, trial length, inclusions AND prices are now read. Prices come from the live pricing API (see "Exact prices"). No number is guessed; derived figures are labelled as arithmetic.

## Exact prices (fetched 2026-12-04, public GET, no login)
Source: https://formula-studio-sync.pages.dev/api/subscription/pricing (HTTP 200, application/json). Raw response:
```json
{"pricing":{"monthlyPrice":249,"annualPrice":2988,"annualDiscountPrice":2249,"offlineLifetimePrice":2990,"usdExchangeRate":50}}
```
| Plan | Price (EGP) | JSON field | Notes |
|---|---|---|---|
| Offline Lifetime | 2990 one-time, one device | offlineLifetimePrice | no renewal; no cloud |
| Cloud Sync, annual | 2249 / year (struck-through list price 2988 / year) | annualDiscountPrice / annualPrice | UI shows 2249 with "2988 قبل الخصم" |
| Monthly (API field only) | 249 / month | monthlyPrice | no monthly plan card is rendered in the app UI, so it is not confirmed as a purchasable plan |
| USD display rate | 50 EGP per USD | usdExchangeRate | UI shows approximate USD = round(EGP / 50) |

Derived by arithmetic from the above (not shown as such by the source): annualPrice 2988 = 12 x 249; discount = 2988 - 2249 = 739 EGP (about 24.7 percent); 2249 / 12 = about 187 EGP per month; approximate USD shown by UI formula: Offline 60, Cloud annual 45 (rounded from 59.8 and 44.98).
Trial: one free week of Cloud Sync, on request, manually activated (see below).

### Ads
Source: https://formula-studio-sync.pages.dev/api/ads (HTTP 200, fetched 2026-12-04). It returns one advertisement (an offer to register a phone number for raw-material/formula deals, link to a Google Form, position "top-right", repeatDays 10, startsAt 1796150040000, endsAt 1798742040000 as epoch ms). **No ad-slot price is shown.**

## Sources read
- Landing page: https://landing.formulastudio.work/ (HTML, 200)
- Landing JS: https://landing.formulastudio.work/assets/main--ZUe1285.js (only download-link logic; calls `/api/downloads`, no prices)
- App bundle: https://app.formulastudio.work/assets/index-6II2vh5C_js (plan cards, trial text, pricing fetch)
- https://app.formulastudio.work/api/subscription/pricing returns the SPA HTML (not data). https://landing.formulastudio.work/api/subscription/pricing returns 404.
- The app bundle shows the real pricing endpoint: `https://formula-studio-sync.pages.dev/api/subscription/pricing` (constant `Ui` in the bundle); it was later fetched successfully (see above). Also named in the bundle: `https://formula-studio-sync.pages.dev/api/ads` (ads data) and `https://formula-studio-landing.ismailabualmagd.workers.dev/api/version`, `https://pos-server.ismailabualmagd.workers.dev` (not fetched).

## Landing page: no pricing section
The landing page (above URL) has no price, plan or "الباقات/الأسعار" section. It shows nav: المشكلة / ماذا يفعل؟ / كيف تبدأ؟ / شروحات البرنامج / أعلن معانا / حمّل التطبيق. Stated points: web app opens in the browser and is installable; desktop for Windows and macOS; Android download; Arabic UI; data saved locally; no constant internet needed for local work; "optional cloud sync is available for activated accounts"; an advertising section for suppliers/manufacturers (no ad price shown).

## Plans (from the app bundle, plan cards in https://app.formulastudio.work/assets/index-6II2vh5C_js)
| Plan | Billing | Price | Currency | Trial |
|---|---|---|---|---|
| Offline Lifetime | one payment, one device, permanent licence ("دفعة واحدة · جهاز واحد", "ترخيص دائم") | 2990 (`offlineLifetimePrice`, source: formula-studio-sync.pages.dev/api/subscription/pricing) | EGP (card shows "جنيه مصري", plus an "≈ USD" line using `usdExchangeRate`, default 50 in code) | none stated |
| Cloud Sync | annual subscription ("اشتراك سنوي"), badge "الأكثر شمولًا" | 2249 per year (`annualDiscountPrice`), with 2988 (`annualPrice`) struck through as "قبل الخصم" | EGP | free trial of one week, requested from inside the app and activated manually by admin; "the seven days start from the activation date" |

The API schema also has a `monthlyPrice` field, but no monthly plan card is rendered, so no monthly plan is visible in the UI. All four price fields must be non-negative integers (bundle validation).

## Includes / excludes (quoted from the bundle)
**Offline Lifetime** includes: all local tools, no renewing subscription; formulation, calculation, analysis, batches and inventory; printing and PDF; local save, import/export of backups; security and bug fixes and moving the licence to another device. Excludes: "Cloud Sync, cloud storage, or sync between devices". One device per licence (device ID code sent to admin).
**Cloud Sync** includes: everything in Offline; all local tools, printing, PDF, inventory; manual, secure sync of company data (sync starts only when pressing "مزامنة الآن"); cloud storage and access from your devices; company account with team-member management (roles seen in code include read_only); access to formulas available to subscribers in the public formula library.

Limits on number of formulas, number of devices for Cloud, or user seat counts: not visible in the pages or bundle read.

## Activation and payment
Both plans are requested in-app, which opens a WhatsApp message to the admin; payment is confirmed and activation done manually (Offline: send device code after payment confirmation; Cloud: create company account, request via WhatsApp, pay, then sync). No online checkout seen.

## Other notes
- Free account trial: one week of Cloud Sync, on request, approved manually.
- Currency selector in the app supports about 23 Arab currencies (EGP default, USD, SAR, KWD, AED, etc.) for display; plan prices are shown in EGP with a USD approximation.
- Public formula library (subscribers only) behind a disclaimer/terms acceptance; bundled raw-material data of 138 oils (ODbL, soapformulator.com) with soap calculator, HLB calculator, preservative assistant.
- Supplier/manufacturer directory with paid ads ("أعلن معانا", verified badge, categories: suppliers, production lines, contract manufacturing). Ad prices not visible.
