# سجل مصادر نقاط البداية (SP-1)

كل رقم هنا اتقرا فعلًا من مصدر اتفتح في الجلسة، ومعاه مكانه في المصدر وكلام المصدر نفسه ودرجة ثقة من L1 لـ L6. مفيش رقم من الذاكرة أو التقدير. الملف ده بيتولّد من ملف بيانات المحرك (`php artisan starting-points:export`) واختبار بيتأكد إنه محدّث. كل ده اقتراحات: مفيش تركيبة اتعتمدت ولا اتحققت.

## التغطية الحقيقية لكل عائلة

عدد أدوار القالب اللي ليها نطاق بمصدر من إجمالي أدوار القالب. الأدوار اللي مفيش لها نطاق بتفضل «مفيش نطاق بمصدر لسه» وفي ملف المهام.

| العائلة | أدوار بنطاق | أدوار مفيش لها نطاق بمصدر | نطاقات مسجلة (كل الأدوار) | تركيبة بمصدر |
| --- | --- | --- | --- | --- |
| سائل أطباق (`dish_liquid`) | 5 / 8 | ماء, حافظ, ملوّن | 11 | مفيش |
| مسحوق غسيل (`laundry_powder`) | 5 / 6 | ملوّن | 18 | مفيش |
| سائل غسيل ملابس (`laundry_liquid`) | 5 / 8 | ماء, حافظ, ملوّن | 14 | مفيش |
| منظف أرضيات (`floor_cleaner`) | 5 / 8 | ماء, حافظ, ملوّن | 8 | مفيش |
| منظف زجاج (`glass_cleaner`) | 4 / 6 | ماء, ملوّن | 9 | مفيش |
| منظف حمامات (`bathroom_cleaner`) | 4 / 7 | ماء, مكثّف, ملوّن | 12 | مفيش |
| مزيل دهون (`degreaser`) | 4 / 7 | ماء, قلوي, ملوّن | 6 | مفيش |
| منعم أقمشة (`fabric_softener`) | 2 / 6 | ماء, مكثّف, حافظ, ملوّن | 5 | مفيش |
| معطر غسيل (`laundry_fragrance`) | 1 / 5 | ماء, سطحي نشط غير أيوني, حافظ, ملوّن | 1 | مفيش |
| شامبو (`shampoo`) | 6 / 9 | ماء, عطر, ملوّن | 24 | مفيش |
| بلسم (`conditioner`) | 3 / 7 | ماء, ضابط pH, عطر, ملوّن | 28 | مفيش |
| صابون يد سائل (`hand_soap`) | 6 / 9 | ماء, عطر, ملوّن | 25 | مفيش |
| شاور جل (`shower_gel`) | 6 / 9 | ماء, عطر, ملوّن | 25 | مفيش |
| صابون بار (`bar_soap`) | 1 / 5 | زيت دهني, قلوي, ماء, ملوّن | 18 | مفيش |
| غسول وجه (`face_wash`) | 3 / 8 | ماء, سطحي نشط أنيوني, مكثّف, ضابط pH, عطر | 19 | مفيش |
| مطهر كحولي (`alcohol_disinfectant`) | 2 / 5 | ماء, عطر, ملوّن | 4 | أيوه |
| مطهر كواترنري (`quat_disinfectant`) | 3 / 6 | ماء, عطر, ملوّن | 5 | مفيش |
| معطر جو رشاش (`room_spray`) | 0 / 5 | ماء, عطر, سطحي نشط غير أيوني, حافظ, ملوّن | 0 | مفيش |
| معطر جو إيروسول (`aerosol_air_freshener`) | 0 / 3 | مذيب, عطر, الغاز الدافع (للإيروسول) | 0 | مفيش |
| ريد ديفيوزر / زيت فواحة (`reed_diffuser`) | 0 / 3 | مذيب, عطر, ملوّن | 0 | مفيش |
| شموع وواكس ميلت (`candle_wax_melt`) | 0 / 3 | شمع, عطر, ملوّن | 0 | مفيش |
| معطر جل (`gel_air_freshener`) | 0 / 5 | ماء, عطر, مادة التجليل, حافظ, ملوّن | 0 | مفيش |
| معطر سيارة (`car_air_freshener`) | 0 / 3 | مذيب, عطر, ملوّن | 0 | مفيش |
| معطر مفارش ومنسوجات (`fabric_air_freshener`) | 0 / 4 | ماء, عطر, سطحي نشط غير أيوني, حافظ | 0 | مفيش |
| لوشن (`lotion`) | 5 / 7 | ماء, عطر | 28 | مفيش |
| كريم (`cream`) | 0 / 0 | — | 22 | مفيش |
| كريم وش (`face_cream`) | 3 / 9 | ماء, مطرٍّ (Emollient), مانع للفقد (Occlusive), مستحلب, مكثّف, عطر | 23 | مفيش |
| بودي بتر (`body_butter`) | 1 / 7 | مطرٍّ (Emollient), مانع للفقد (Occlusive), مستحلب, ماء, مرطّب, عطر | 22 | مفيش |
| جل مرطب (`moisturising_gel`) | 2 / 7 | ماء, مرطّب, مكثّف, ضابط pH, عطر | 22 | مفيش |
| كريم يد (`hand_cream`) | 1 / 8 | ماء, مطرٍّ (Emollient), مانع للفقد (Occlusive), مستحلب, مرطّب, مكثّف, عطر | 22 | مفيش |
| مرطب شعر (`hair_moisturiser`) | 2 / 8 | ماء, مطرٍّ (Emollient), مستحلب, مرطّب, مكثّف, عطر | 28 | مفيش |
| واقي شمس (`sunscreen`) | 0 / 0 | — | 46 | مفيش |
| ماسك (`mask`) | 0 / 0 | — | 22 | مفيش |
| كريم تنظيف (`cleansing_cream`) | 0 / 0 | — | 22 | مفيش |
| رغوة تنظيف (`cleansing_foam`) | 0 / 0 | — | 22 | مفيش |
| كلور / مبيض (`chlorine_bleach`) | 2 / 3 | ماء | 2 | مفيش |

## المصادر

| المعرّف | العنوان | الرابط | اتقرا في | الثقة |
| --- | --- | --- | --- | --- |
| `cosing-annex-v` | CosIng (European Commission), Annex V of Regulation (EC) No 1223/2009: list of preservatives allowed in cosmetic products (export-csv, last update 13/11/2026) | https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/V/export-csv | 2026-12-04 | قاعدة بيانات تنظيمية |
| `cosing-annex-iii` | CosIng (European Commission), Annex III of Regulation (EC) No 1223/2009: substances restricted in cosmetic products (export-csv, last update 13/11/2026) | https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/III/export-csv | 2026-12-04 | قاعدة بيانات تنظيمية |
| `cosing-annex-vi` | CosIng (European Commission), Annex VI of Regulation (EC) No 1223/2009: UV filters allowed in cosmetic products (export-csv, last update 13/11/2026) | https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/VI/export-csv | 2026-12-04 | قاعدة بيانات تنظيمية |
| `who-handrub-guide` | Guide to Local Production: WHO-recommended Handrub Formulations (revised April 2010) | https://www.who.int/docs/default-source/documents/guidelines/guide-to-local-production.pdf?sfvrsn=357b4129_4 | 2026-12-04 | مرجع علمي |
| `oiml-r22` | OIML R 22 (1975), International alcoholometric tables (used by the engine to convert % v/v to % w/w at 20 C) | https://www.oiml.org/en/files/pdf_r/r022-e75.pdf | 2026-11-21 | مواصفة قياسية |
| `hera-aes-hh` | HERA Risk Assessment of Alcohol Ethoxysulphates (AES), human health | https://www.heraproject.com/wp-content/uploads/2025/08/1-HH-04-HERA-AES-HH-web-wd.pdf | 2026-12-04 | مرجع علمي |
| `hera-as` | HERA Risk Assessment of Alkyl Sulphates (AS), human health | https://www.heraproject.com/wp-content/uploads/2025/08/3-HH-04-HERA-AS-HH-web-wd.pdf | 2026-12-04 | مرجع علمي |
| `hera-las` | HERA Risk Assessment of Linear Alkylbenzene Sulphonate (LAS), revised April 2013 | https://www.heraproject.com/wp-content/uploads/2025/08/HERA-LAS-revised-April-2013-Final1.pdf | 2026-12-04 | مرجع علمي |
| `hera-fas` | HERA Risk Assessment of Fatty Acid Salts, human health | https://www.heraproject.com/wp-content/uploads/2025/08/5-HH-04-HERA-Fatty-acid-salts-HH-web-wd.pdf | 2026-12-04 | مرجع علمي |
| `hera-ae` | HERA Risk Assessment of Alcohol Ethoxylates (AE), version 2.3, September 2009 | https://www.heraproject.com/wp-content/uploads/2025/08/34-F-09-HERA-AE-Report-Version-2-3-Sept-09.pdf | 2026-12-04 | مرجع علمي |
| `hera-capb` | HERA Human Health Risk Assessment of Cocamidopropyl Betaine | https://www.heraproject.com/wp-content/uploads/2025/08/45-HH-E101023F-D12F-6A30-DEB0770E9BF8E4D0.pdf | 2026-12-04 | مرجع علمي |
| `hera-eq` | HERA Risk Assessment of Esterquats (EQ), human health | https://www.heraproject.com/wp-content/uploads/2025/08/17-HH-HERA-EQ-HH-TM-finalDraft-24Nov-web.pdf | 2026-12-04 | مرجع علمي |
| `hera-stpp` | HERA Risk Assessment of Sodium Tripolyphosphate (STPP) | https://www.heraproject.com/wp-content/uploads/2025/08/13-F-04-HERA-STPP-full-web-wd.pdf | 2026-12-04 | مرجع علمي |
| `hera-carbonate` | HERA Risk Assessment of Sodium Carbonate (revised version 2) | https://www.heraproject.com/wp-content/uploads/2025/08/10-F-05_HERA_sodium_carbonate_revised_version2-.pdf | 2026-12-04 | مرجع علمي |
| `hera-silicates` | HERA Risk Assessment of Soluble Silicates (final draft for public comment, February 2005) | https://www.heraproject.com/wp-content/uploads/2025/08/14-F-05-RA-Risk-Assessment-of-Soluble-Silicates-final-draft.pdf | 2026-12-04 | مرجع علمي |
| `hera-zeolite` | HERA Risk Assessment of Zeolite A | https://www.heraproject.com/wp-content/uploads/2025/08/8-F-BE8D7CFF-A805-0020-23F16E4B786891E8.pdf | 2026-12-04 | مرجع علمي |
| `hera-paama` | HERA Risk Assessment of Polycarboxylates (P-AA/MA copolymers), final v3, March 2014 | https://www.heraproject.com/wp-content/uploads/2025/08/HERA_P-AAMA_final_v3_03032014.pdf | 2026-12-04 | مرجع علمي |
| `hera-sulphate` | HERA Human and Environmental Risk Assessment of Sodium Sulfate, version 2 | https://www.heraproject.com/wp-content/uploads/2025/08/39-F-06_Sodium_Sulfate_Human_and_Environmental_Risk_Assessment_V2.pdf | 2026-12-04 | مرجع علمي |
| `hera-citric` | HERA Risk Assessment of Citric Acid and its salts (version 1, April 2005) | https://www.heraproject.com/wp-content/uploads/2025/08/37-F-05-HERA_citricacid_version1_April05.pdf | 2026-12-04 | مرجع علمي |
| `hera-phosphonates` | HERA Risk Assessment of Phosphonates | https://www.heraproject.com/wp-content/uploads/2025/08/30-F-04-HERA-Phosphonates-Full-web-wd.pdf | 2026-12-04 | مرجع علمي |
| `hera-ipa` | HERA Risk Assessment for Isopropanol (draft, 3 May 2005) | https://www.heraproject.com/wp-content/uploads/2025/08/20-F-20-HH-05_IPA-Report_12May20051.pdf | 2026-12-04 | مرجع علمي |
| `hera-pnb` | HERA Risk Assessment of Propylene Glycol n-Butyl Ether (PnB), October 2005 | https://www.heraproject.com/wp-content/uploads/2025/08/41-F-HERA_PnB_RA_Oct2005.pdf | 2026-12-04 | مرجع علمي |
| `hera-degbe` | HERA Risk Assessment of Diethylene Glycol n-Butyl Ether (DEGBE), September 2005 | https://www.heraproject.com/wp-content/uploads/2025/08/40-F-DEGBE-Sept-2005.pdf | 2026-12-04 | مرجع علمي |
| `hera-musks` | HERA Environmental Risk Assessment of the Polycyclic Musks AHTN and HHCB | https://www.heraproject.com/wp-content/uploads/2025/08/29-E-04_pcm_HHCB_AHTN_HERA_Environmenta_DISCLed26.pdf | 2026-12-04 | مرجع علمي |
| `hera-protease` | HERA Risk Assessment of Subtilisin (protease), final edition | https://www.heraproject.com/wp-content/uploads/2025/08/22-F-07_PROTEASE_HERA_Final-Edition-unsecured-PDFA-1b.pdf | 2026-12-04 | مرجع علمي |
| `hera-enzymes` | HERA Bridging document for amylase, cellulase and lipase (28 October 2005) | https://www.heraproject.com/wp-content/uploads/2025/08/38-F-Hera_Bridging_document_28.10.05.pdf | 2026-12-04 | مرجع علمي |
| `cpdat-chemexpo` | US EPA ChemExpo (CPDat) bulk composition download of 2026-12-04: reported amounts of substances in consumer products, min / median / max computed by etl:cpdat from "reported" records only | https://comptox.epa.gov/chemexpo/get_data/ | 2026-12-04 | مرجع علمي |

## النطاقات من المصدر cosing-annex-v

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `cosing-annex-v-4-all` | `personal_care`*, `skincare`* | حافظ | SORBIC ACID / CALCIUM SORBATE / SODIUM SORBATE / POTASSIUM SORBATE | كل الاستخدامات | w/w | — | — | 0.6 | Annex V, reference number 4 | 0.6% (acid) |
| `cosing-annex-v-13-all` | `personal_care`*, `skincare`* | حافظ | Dehydroacetic acid / SODIUM DEHYDROACETATE | كل الاستخدامات | w/w | — | — | 0.6 | Annex V, reference number 13 | 0.6% (as acid) |
| `cosing-annex-v-29-all` | `personal_care`*, `skincare`* | حافظ | PHENOXYETHANOL | كل الاستخدامات | w/w | — | — | 1.0 | Annex V, reference number 29 | 1.0% |
| `cosing-annex-v-34-all` | `personal_care`*, `skincare`* | حافظ | BENZYL ALCOHOL | كل الاستخدامات | w/w | — | — | 1.0 | Annex V, reference number 34 | 1.0% |
| `cosing-annex-v-33-all` | `personal_care`*, `skincare`* | حافظ | DMDM HYDANTOIN | كل الاستخدامات | w/w | — | — | 0.6 | Annex V, reference number 33 | 0.6% |
| `cosing-annex-v-27-all` | `personal_care`*, `skincare`* | حافظ | IMIDAZOLIDINYL UREA | كل الاستخدامات | w/w | — | — | 0.6 | Annex V, reference number 27 | 0.6% |
| `cosing-annex-v-46-all` | `personal_care`*, `skincare`* | حافظ | DIAZOLIDINYL UREA | كل الاستخدامات | w/w | — | — | 0.5 | Annex V, reference number 46 | 0.5% |
| `cosing-annex-v-51-all` | `personal_care`*, `skincare`* | حافظ | SODIUM HYDROXYMETHYLGLYCINATE | كل الاستخدامات | w/w | — | — | 0.5 | Annex V, reference number 51 | 0.5% |
| `cosing-annex-v-50-all` | `personal_care`*, `skincare`* | حافظ | CHLORPHENESIN | كل الاستخدامات | w/w | — | — | 0.3 | Annex V, reference number 50 | 0.3% |
| `cosing-annex-v-2-all` | `personal_care`*, `skincare`* | حافظ | PROPIONIC ACID / AMMONIUM PROPIONATE / CALCIUM PROPIONATE / MAGNESIUM PROPIONATE / POTASSIUM PROPIONATE / SODIUM PROPION | كل الاستخدامات | w/w | — | — | 2 | Annex V, reference number 2 | 2% (acid) |
| `cosing-annex-v-11-all` | `personal_care`*, `skincare`* | حافظ | CHLOROBUTANOL | كل الاستخدامات | w/w | — | — | 0.5 | Annex V, reference number 11 | 0.5% |
| `cosing-annex-v-1-rinse_off` | `personal_care`*, `skincare`* | حافظ | Benzoic acid / Sodium benzoate | منتجات بتتشطف | w/w | — | — | 2.5 | Annex V, reference number 1 | a) 2.5% (acid) b) 1.7% (acid) c) 0.5% (acid) |
| `cosing-annex-v-1-leave_on` | `personal_care`*, `skincare`* | حافظ | Benzoic acid / Sodium benzoate | منتجات بتفضل على البشرة | w/w | — | — | 0.5 | Annex V, reference number 1 | a) 2.5% (acid) b) 1.7% (acid) c) 0.5% (acid) |
| `cosing-annex-v-12-all` | `personal_care`*, `skincare`* | حافظ | Methylparaben / Ethylparaben and their salts | كل الاستخدامات | w/w | — | — | 0.4 | Annex V, reference number 12 | 0,4% (as acid) for single ester 0,8% (as acid) for mixtures of esters |
| `cosing-annex-v-12a-all` | `personal_care`*, `skincare`* | حافظ | Propylparaben / Butylparaben and their salts | كل الاستخدامات | w/w | — | — | 0.14 | Annex V, reference number 12 a | - 0,14% (as acid) for the sum of the individual concentrations - 0,8% (as acid) for mixtures of substances mentioned in entry 12 and 12a, here the sum of the individual concentrations of butyl and propylparaben and their salts does not exceed 0,14% |
| `cosing-annex-v-39-rinse_off` | `personal_care`*, `skincare`* | حافظ | Methylchloroisothiazolinone and Methylisothiazolinone (3:1) | منتجات بتتشطف | w/w | — | — | 0.0015 | Annex V, reference number 39 | 0.0015% (of a mixture in the ratio 3:1 of 5-Chloro-2-methyl-isothiazol-3(2H)-one and 2-Methylisothiazol-3(2H)-one |
| `cosing-annex-v-57-rinse_off` | `personal_care`*, `skincare`* | حافظ | Methylisothiazolinone | منتجات بتتشطف | w/w | — | — | 0.0015 | Annex V, reference number 57 | 0,0015 % Rinse-off products |

## النطاقات من المصدر cosing-annex-iii

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `cosing-annex-iii-286-rinse_off_hair` | `conditioner`, `hair_moisturiser` | عامل تنعيم كاتيوني | Cetrimonium chloride / Steartrimonium chloride (individual or sum) | منتجات شعر بتتشطف | w/w | — | — | 2.5 | Annex III, reference number 286 | (a) 2,5% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride (b) 1,0% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride (c) 0,5% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride |
| `cosing-annex-iii-286-leave_on_hair` | `conditioner`, `hair_moisturiser` | عامل تنعيم كاتيوني | Cetrimonium chloride / Steartrimonium chloride (individual or sum) | منتجات شعر بتفضل | w/w | — | — | 1.0 | Annex III, reference number 286 | (a) 2,5% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride (b) 1,0% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride (c) 0,5% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride |
| `cosing-annex-iii-286-leave_on_face` | `conditioner`, `hair_moisturiser` | عامل تنعيم كاتيوني | Cetrimonium chloride / Steartrimonium chloride (individual or sum) | منتجات وش بتفضل | w/w | — | — | 0.5 | Annex III, reference number 286 | (a) 2,5% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride (b) 1,0% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride (c) 0,5% for the individual concentrarions or the sum of the individual concentrations of cetrimonium chloride and streartrimonium chloride |
| `cosing-annex-iii-287-rinse_off_hair` | `conditioner`, `hair_moisturiser` | عامل تنعيم كاتيوني | Behentrimonium chloride (individual or sum with C16/C18) | منتجات شعر بتتشطف | w/w | — | — | 5.0 | Annex III, reference number 287 | (a) 5,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. (b) 3,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. (c) 3,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. |
| `cosing-annex-iii-287-leave_on_hair` | `conditioner`, `hair_moisturiser` | عامل تنعيم كاتيوني | Behentrimonium chloride (individual or sum with C16/C18) | منتجات شعر بتفضل | w/w | — | — | 3.0 | Annex III, reference number 287 | (a) 5,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. (b) 3,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. (c) 3,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. |
| `cosing-annex-iii-287-leave_on_face` | `conditioner`, `hair_moisturiser` | عامل تنعيم كاتيوني | Behentrimonium chloride (individual or sum with C16/C18) | منتجات وش بتفضل | w/w | — | — | 3.0 | Annex III, reference number 287 | (a) 5,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. (b) 3,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. (c) 3,0% for the individual concentration of behentrimonium chloride or the sum of the individual concentrations of cetrimonium chloride, steartrimonium chloride and behentrimonium chloride, while at the same time respecting the relevant maximum concentration for the sum of cetrimonium chloride and streartrimonium chloride set out in entry 286. |
| `cosing-annex-iii-98-rinse_off_hair` | `skincare`* | مكوّن فعّال للبشرة | Salicylic acid | منتجات شعر بتتشطف | w/w | — | — | 3.0 | Annex III, reference number 98 | (a) 3.0% (b) 2.0% (c) 0.5% |
| `cosing-annex-iii-98-other` | `skincare`* | مكوّن فعّال للبشرة | Salicylic acid | باقي المنتجات (بحسب نص المصدر) | w/w | — | — | 2.0 | Annex III, reference number 98 | (a) 3.0% (b) 2.0% (c) 0.5% |
| `cosing-annex-iii-98-body_lotion` | `skincare`* | مكوّن فعّال للبشرة | Salicylic acid | لوشن الجسم وما شابهه (بحسب نص المصدر) | w/w | — | — | 0.5 | Annex III, reference number 98 | (a) 3.0% (b) 2.0% (c) 0.5% |
| `cosing-annex-iii-376-body_lotion` | `skincare`* | مكوّن فعّال للبشرة | Retinol / Retinyl acetate / Retinyl palmitate | لوشن الجسم وما شابهه (بحسب نص المصدر) | w/w | — | — | 0.05 | Annex III, reference number 376 | (a) 0,05 % Retinol Equivalent (RE) (b) 0,3 % RE |
| `cosing-annex-iii-376-other` | `skincare`* | مكوّن فعّال للبشرة | Retinol / Retinyl acetate / Retinyl palmitate | باقي المنتجات (بحسب نص المصدر) | w/w | — | — | 0.3 | Annex III, reference number 376 | (a) 0,05 % Retinol Equivalent (RE) (b) 0,3 % RE |

## النطاقات من المصدر cosing-annex-vi

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `cosing-annex-vi-2-all` | `sunscreen` | مكوّن فعّال للبشرة | Camphor benzalkonium methosulfate | كل الاستخدامات | w/w | — | — | 6 | Annex VI, reference number 2 | 6% |
| `cosing-annex-vi-3-all` | `sunscreen` | مكوّن فعّال للبشرة | HOMOSALATE | كل الاستخدامات | w/w | — | — | 7.34 | Annex VI, reference number 3 | 7,34 % |
| `cosing-annex-vi-6-all` | `sunscreen` | مكوّن فعّال للبشرة | PHENYLBENZIMIDAZOLE SULFONIC ACID | كل الاستخدامات | w/w | — | — | 8 | Annex VI, reference number 6 | 8%(as acid) |
| `cosing-annex-vi-7-all` | `sunscreen` | مكوّن فعّال للبشرة | TEREPHTHALYLIDENE DICAMPHOR SULFONIC ACID | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 7 | 10%(as acid) |
| `cosing-annex-vi-8-all` | `sunscreen` | مكوّن فعّال للبشرة | Butyl Methoxydibenzoylmethane | كل الاستخدامات | w/w | — | — | 5 | Annex VI, reference number 8 | 5% |
| `cosing-annex-vi-9-all` | `sunscreen` | مكوّن فعّال للبشرة | BENZYLIDENE CAMPHOR SULFONIC ACID | كل الاستخدامات | w/w | — | — | 6 | Annex VI, reference number 9 | 6%(as acid) |
| `cosing-annex-vi-11-all` | `sunscreen` | مكوّن فعّال للبشرة | POLYACRYLAMIDOMETHYL BENZYLIDENE CAMPHOR | كل الاستخدامات | w/w | — | — | 6 | Annex VI, reference number 11 | 6% |
| `cosing-annex-vi-12-all` | `sunscreen` | مكوّن فعّال للبشرة | ETHYLHEXYL METHOXYCINNAMATE | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 12 | 10% |
| `cosing-annex-vi-13-all` | `sunscreen` | مكوّن فعّال للبشرة | PEG-25 PABA | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 13 | 10% |
| `cosing-annex-vi-14-all` | `sunscreen` | مكوّن فعّال للبشرة | Isoamyl p-Methoxycinnamate | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 14 | 10% |
| `cosing-annex-vi-15-all` | `sunscreen` | مكوّن فعّال للبشرة | Ethylhexyl Triazone | كل الاستخدامات | w/w | — | — | 5 | Annex VI, reference number 15 | 5% |
| `cosing-annex-vi-16-all` | `sunscreen` | مكوّن فعّال للبشرة | DROMETRIZOLE TRISILOXANE | كل الاستخدامات | w/w | — | — | 15 | Annex VI, reference number 16 | 15% |
| `cosing-annex-vi-17-all` | `sunscreen` | مكوّن فعّال للبشرة | DIETHYLHEXYL BUTAMIDO TRIAZONE | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 17 | 10% |
| `cosing-annex-vi-20-all` | `sunscreen` | مكوّن فعّال للبشرة | ETHYLHEXYL SALICYLATE | كل الاستخدامات | w/w | — | — | 5 | Annex VI, reference number 20 | 5% |
| `cosing-annex-vi-21-all` | `sunscreen` | مكوّن فعّال للبشرة | ETHYLHEXYL DIMETHYL PABA | كل الاستخدامات | w/w | — | — | 8 | Annex VI, reference number 21 | 8% |
| `cosing-annex-vi-22-all` | `sunscreen` | مكوّن فعّال للبشرة | Benzophenone-4; Benzophenone-5 | كل الاستخدامات | w/w | — | — | 5 | Annex VI, reference number 22 | 5%(as acid) |
| `cosing-annex-vi-23-all` | `sunscreen` | مكوّن فعّال للبشرة | METHYLENE BIS-BENZOTRIAZOLYL TETRAMETHYLBUTYLPHENOL | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 23 | 10% |
| `cosing-annex-vi-24-all` | `sunscreen` | مكوّن فعّال للبشرة | DISODIUM PHENYL DIBENZIMIDAZOLE TETRASULFONATE | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 24 | 10%(as acid) |
| `cosing-annex-vi-25-all` | `sunscreen` | مكوّن فعّال للبشرة | BIS-ETHYLHEXYLOXYPHENOL METHOXYPHENYL TRIAZINE | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 25 | 10% |
| `cosing-annex-vi-26-all` | `sunscreen` | مكوّن فعّال للبشرة | Polysilicone-15 | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 26 | 10% |
| `cosing-annex-vi-28-all` | `sunscreen` | مكوّن فعّال للبشرة | DIETHYLAMINO HYDROXYBENZOYL HEXYL BENZOATE | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 28 | 10% |
| `cosing-annex-vi-29-all` | `sunscreen` | مكوّن فعّال للبشرة | TRIS-BIPHENYL TRIAZINE / TRIS-BIPHENYL TRIAZINE (NANO) | كل الاستخدامات | w/w | — | — | 10 | Annex VI, reference number 29 | 10% |
| `cosing-annex-vi-31-all` | `sunscreen` | مكوّن فعّال للبشرة | PHENYLENE BIS-DIPHENYLTRIAZINE | كل الاستخدامات | w/w | — | — | 5 | Annex VI, reference number 31 | 5% |
| `cosing-annex-vi-32-all` | `sunscreen` | مكوّن فعّال للبشرة | Methoxypropylamino Cyclohexenylidene Ethoxyethylcyanoacetate | كل الاستخدامات | w/w | — | — | 3 | Annex VI, reference number 32 | 3% |

## النطاقات من المصدر who-handrub-guide

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `who-handrub-ethanol-vv` | `alcohol_disinfectant` | كحول (مادة مطهرة فعالة) | Ethanol | كل الاستخدامات | v/v | 75 | 80 | 85 | Part A, Formulation 1 final concentrations (p.4) and quality-control note on the accepted limits (target 80%, limits 75%-85%) | Ethanol 80% (v/v)... The accepted limits should be fixed to ± 5% of the target concentration (75%–85% for ethanol). |
| `who-handrub-ethanol-ww` | `alcohol_disinfectant` | كحول (مادة مطهرة فعالة) | Ethanol | كل الاستخدامات | w/w | 67.82 | 73.48 | 79.40 | WHO % v/v (see who-handrub-ethanol-vv) converted by the engine with OIML R 22 at 20 C | 75%, 80%, 85% v/v ethanol |
| `who-handrub-ipa-vv` | `alcohol_disinfectant` | كحول (مادة مطهرة فعالة) | Isopropyl alcohol | كل الاستخدامات | v/v | — | 75 | — | Part A, Formulation 2 final concentrations (p.4) | Isopropyl alcohol 75% (v/v) |
| `who-handrub-glycerol-vv` | `alcohol_disinfectant` | مرطّب | Glycerol | كل الاستخدامات | v/v | — | 1.45 | — | Part A, final concentrations (p.4); Part B, glycerol and other humectants or emollients | Glycerol 1.45% (v/v) |

## النطاقات من المصدر hera-aes-hh

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-aes-laundry-powder` | `laundry_powder` | سطحي نشط أنيوني | Alcohol ethoxysulphates (AES) | منظفات منزلية (بصياغة المصدر) | w/w | 0.1 | — | 0.8 | Section 4.1.1 Product Types, PDF page 9 | laundry powders (typical concentration range: 0.1 – 0.8%) |
| `hera-aes-laundry-liquid` | `laundry_liquid` | سطحي نشط أنيوني | Alcohol ethoxysulphates (AES) | منظفات منزلية (بصياغة المصدر) | w/w | 1.5 | — | 18 | Section 4.1.1 Product Types, PDF page 9 | laundry liquids (typical concentration range: 1.5 – 18%) |
| `hera-aes-dish-liquid` | `dish_liquid` | سطحي نشط أنيوني | Alcohol ethoxysulphates (AES) | منظفات منزلية (بصياغة المصدر) | w/w | 3 | — | 27 | Section 4.1.1 Product Types, PDF page 9 | dishwashing liquids (typical concentration range: 3 – 27%) |
| `hera-aes-hard-surface` | `floor_cleaner`, `bathroom_cleaner` | سطحي نشط أنيوني | Alcohol ethoxysulphates (AES) | منظفات الأسطح الصلبة (بصياغة المصدر) | w/w | 0.3 | — | 3.1 | Section 4.1.1 Product Types, PDF page 9 | hard surface (typical concentration range: 0.3 – 3.1%) |
| `hera-aes-toilet` | `bathroom_cleaner` | سطحي نشط أنيوني | Alcohol ethoxysulphates (AES) | منظفات التواليت (بصياغة المصدر) | w/w | 3.5 | — | 6 | Section 4.1.1 Product Types, PDF page 9 | toilet cleaners (typical concentration range: 3.5 – 6%) |

## النطاقات من المصدر hera-as

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-as-laundry-powder` | `laundry_powder` | سطحي نشط أنيوني | Alkyl sulphates (AS) | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 10 | Section 5.1.1 Product Types, PDF page 5 | laundry powders and liquids (maximum concentration in regular and compact formulations 10%) |
| `hera-as-laundry-liquid` | `laundry_liquid` | سطحي نشط أنيوني | Alkyl sulphates (AS) | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 10 | Section 5.1.1 Product Types, PDF page 5 | laundry powders and liquids (maximum concentration in regular and compact formulations 10%) |
| `hera-as-dish-liquid` | `dish_liquid` | سطحي نشط أنيوني | Alkyl sulphates (AS) | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 16.5 | Section 5.1.1 Product Types, PDF page 5 | hand dishwashing liquids (maximum concentration 16.5% |
| `hera-as-hard-surface` | `floor_cleaner`, `bathroom_cleaner` | سطحي نشط أنيوني | Alkyl sulphates (AS) | منظفات الأسطح الصلبة (بصياغة المصدر) | w/w | — | — | 8 | Section 5.1.1 Product Types, PDF page 5 | hard surface and bathroom cleaners (maximum concentration: 8%) |

## النطاقات من المصدر hera-las

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-las-laundry-powder` | `laundry_powder` | سطحي نشط أنيوني | Linear alkylbenzene sulphonate (LAS) | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 22 | Section on consumer exposure, pre-treatment of clothes, PDF page 39 | Highest concentration of LAS in powder laundry detergents amounts to 22% (internal AISE data) |
| `hera-las-laundry-liquid` | `laundry_liquid` | سطحي نشط أنيوني | Linear alkylbenzene sulphonate (LAS) | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 14 | Section on consumer exposure, pre-treatment of clothes, PDF page 39 | Highest concentration of LAS in liquid laundry detergents amounts to 14% (140 mg/ml) (internal AISE data) |

## النطاقات من المصدر hera-fas

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-fas-laundry-liquid` | `laundry_liquid` | سطحي نشط أنيوني | Fatty acid salts (soap) | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 20 | Section on direct skin contact, hand-washed laundry, PDF page 9 | The highest concentration of fatty acid salts in laundry detergents is 20% (for liquid detergent) |

## النطاقات من المصدر hera-ae

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-ae-regular` | `laundry_powder`, `laundry_liquid` | سطحي نشط غير أيوني | Alcohol ethoxylates (AE) | تركيبات عادية | w/w | 0 | — | 15 | Table 5.1, PDF page 137 | Regular laundry detergents 0.0 - 15.0% 0.0 - 13.5% |
| `hera-ae-compact` | `laundry_powder`, `laundry_liquid` | سطحي نشط غير أيوني | Alcohol ethoxylates (AE) | تركيبات مركّزة (كومباكت) | w/w | 0 | — | 24 | Table 5.1, PDF page 137 | Compact laundry detergents 0.0 - 24.0% 0.0 - 24.0% |
| `hera-ae-surface` | `floor_cleaner`, `glass_cleaner`, `bathroom_cleaner`, `degreaser` | سطحي نشط غير أيوني | Alcohol ethoxylates (AE) | منظفات الأسطح (بصياغة المصدر) | w/w | 0 | — | 22 | Table 5.1, PDF page 137 | Surface cleaners 0.0 - 22.0% 0.0 - 7.0% |
| `hera-ae-toilet` | `bathroom_cleaner` | سطحي نشط غير أيوني | Alcohol ethoxylates (AE) | منظفات التواليت (بصياغة المصدر) | w/w | 0 | — | 16 | Table 5.1, PDF page 137 | Toilet cleaner 0.0 - 16% 0.0 - 16.0% |

## النطاقات من المصدر hera-capb

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-capb-dish-regular` | `dish_liquid` | سطحي نشط أمفوتيري | Cocamidopropyl betaine (as 100 % active) | تركيبات عادية | w/w | 0 | — | 10 | Table 4, PDF page 12 | Hand dishwashing Liquid (regular) 0 10 2-5 |
| `hera-capb-dish-concentrate` | `dish_liquid` | سطحي نشط أمفوتيري | Cocamidopropyl betaine (as 100 % active) | مركّزات | w/w | 0 | — | 11 | Table 4, PDF page 12 | Liquid (concentrate) 0 11 0.6-8 |
| `hera-capb-personal-care` | `shampoo`, `hand_soap`, `shower_gel`, `face_wash` | سطحي نشط أمفوتيري | Cocamidopropyl betaine (active matter) | كل الاستخدامات | w/w | 0.03 | — | 15 | Section 3 Substance information, use paragraph (Swiss product register 2004 and Hunter et al. 1998 as cited), PDF page 10 | The reported concentrations of cocamidopropyl betaine in cleaning and personal care products range from 0.1 to 50% (0.03 to 15% active) |

## النطاقات من المصدر hera-eq

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-eq-regular` | `fabric_softener` | عامل تنعيم كاتيوني | Esterquats (EQ) | تركيبات عادية | w/w | 0 | — | 5.3 | Table 13, PDF page 7 | Liquid Regular 0.0 – 5.3 % 3.5 – 5.1 % |
| `hera-eq-concentrate` | `fabric_softener` | عامل تنعيم كاتيوني | Esterquats (EQ) | مركّزات | w/w | 6.8 | — | 23 | Table 13, PDF page 7 | Liquid Concentrate 6.8 – 23% 11.2 – 23% |

## النطاقات من المصدر hera-stpp

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-stpp-regular-powder` | `laundry_powder` | مادة بنّاءة | Sodium tripolyphosphate (STPP) | تركيبات عادية | w/w | 10 | — | 43 | Section 5.1.1 Product Types, Table 8 (AISE 2000), PDF page 26 | LAUNDRY REGULAR Powder 10 43 20-25 |
| `hera-stpp-compact-powder` | `laundry_powder` | مادة بنّاءة | Sodium tripolyphosphate (STPP) | تركيبات مركّزة (كومباكت) | w/w | 25 | — | 40 | Section 5.1.1 Product Types, Table 8 (AISE 2000), PDF page 26 | LAUNDRY COMPACT Powder 25 40 30-33 |

## النطاقات من المصدر hera-carbonate

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-carbonate-laundry` | `laundry_powder` | مادة بنّاءة | Sodium carbonate | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 30 | Section on consumer exposure, hand washing, PDF page 14 | The highest concentration of sodium carbonates in laundry detergents amounts to 30 %. |

## النطاقات من المصدر hera-silicates

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-silicates-laundry-powder` | `laundry_powder` | مادة بنّاءة | Soluble silicates | تركيبات عادية | w/w | — | — | 15 | Section 4.1.1.2 Contact from pre-treatment of clothes, PDF page 32 | The highest concentration of soluble silicates in powder laundry detergents (regular) and powder bleach (undiluted) is 15 % |

## النطاقات من المصدر hera-zeolite

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-zeolite-laundry` | `laundry_powder` | مادة بنّاءة | Zeolite A (sodium aluminium silicate) | منظفات منزلية (بصياغة المصدر) | w/w | — | — | 34.2 | Section 5.1.3.7 Accidental or intentional overexposure, PDF page 25 | As this product may contain up to 34.2 % of sodium aluminium silicates |

## النطاقات من المصدر hera-paama

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-paama-laundry-powder` | `laundry_powder` | مادة بنّاءة | Polycarboxylate copolymer (P-AA/MA) | منظفات منزلية (بصياغة المصدر) | w/w | — | 3.0 | — | Section 3.3 Use Applications Summary, PDF page 7 | A typical concentration of P-AA/MA in these products is approximately 3.0 %. |

## النطاقات من المصدر hera-sulphate

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-sulphate-laundry` | `laundry_powder` | مالئ | Sodium sulfate | منظفات منزلية (بصياغة المصدر) | w/w | 0 | 20.8 | 56.7 | Section 2 Substance information (SSPA 2003), PDF page 4 | Sodium sulfate concentrations in household detergents used for textile laundering (powders and tablets) vary widely, ranging from 0 to 56.7 % with an average of 20.8% |

## النطاقات من المصدر hera-citric

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-citric-laundry` | `laundry_liquid` | ضابط pH | Citric acid and trisodium citrate | منظفات منزلية (بصياغة المصدر) | w/w | 0 | — | 10 | Section 1 Substance information, Table 1 (survey of 8 detergent manufacturers, 2002), PDF page 3 | Laundry detergents 0-10% |
| `hera-citric-surface-ph` | `floor_cleaner`, `glass_cleaner` | ضابط pH | Citric acid and trisodium citrate | منظفات الأسطح (بصياغة المصدر) | w/w | 0 | — | 30 | Section 1 Substance information, Table 1 (survey of 8 detergent manufacturers, 2002), PDF page 3 | Surface Cleaners 0-30% |
| `hera-citric-surface-acid` | `bathroom_cleaner` | حمض | Citric acid and trisodium citrate | منظفات الأسطح (بصياغة المصدر) | w/w | 0 | — | 30 | Section 1 Substance information, Table 1 (survey of 8 detergent manufacturers, 2002), PDF page 3 | Surface Cleaners 0-30% |
| `hera-citric-toilet` | `bathroom_cleaner` | حمض | Citric acid and trisodium citrate | منظفات التواليت (بصياغة المصدر) | w/w | 0 | — | 7 | Section 1 Substance information, Table 1 (survey of 8 detergent manufacturers, 2002), PDF page 3 | Toilet Cleaners 0-7% |

## النطاقات من المصدر hera-phosphonates

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-phosphonates-surface` | `degreaser` | عامل مخلّب | Phosphonates (HEDP, DTPMP, ATMP), as active acid | منظفات الأسطح (بصياغة المصدر) | w/w | 0.05 | — | 0.50 | Section 5.1.1 Product types, Table 18, PDF page 36 | Surface cleaners HEDP, DTPMP, 0.05-0.50 % 0.18-0.50 % ATMP |

## النطاقات من المصدر hera-ipa

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-ipa-surface` | `floor_cleaner`, `glass_cleaner`, `degreaser` | مذيب | Isopropanol | منظفات الأسطح (بصياغة المصدر) | w/w | 0 | — | 15 | Section 2, Table 1 (AISE, unpublished data), PDF page 5 | Surface cleaners 0.0 – 15.0 % |

## النطاقات من المصدر hera-pnb

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-pnb-hard-surface` | `floor_cleaner`, `degreaser` | مذيب | Propylene glycol n-butyl ether (PnB) | منظفات الأسطح الصلبة (بصياغة المصدر) | w/w | 0 | — | 6.7 | Section 2, use in household cleaning products, PDF page 5 | Currently it is only used in hard surface cleaners at levels varying from 0 – 6.7%. |
| `hera-pnb-spray` | `glass_cleaner` | مذيب | Propylene glycol n-butyl ether (PnB) | منظفات الرش والمناديل | w/w | 0.5 | — | 4 | Section 2, use in household cleaning products, PDF page 5 | In spray cleaners and surface wipes, PnB is typically used at concentrations from 0.5 – 2.5% with a maximum of 4%. |

## النطاقات من المصدر hera-degbe

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-degbe-hard-surface` | `floor_cleaner`, `glass_cleaner`, `degreaser` | مذيب | Diethylene glycol n-butyl ether (DEGBE) | منظفات الأسطح الصلبة (بصياغة المصدر) | w/w | 0.01 | — | 6 | Section 3 Substance information (AISE 2002 data), PDF page 6 | The typical concentration of DEGBE in surface cleaning products now ranges from 0.01 to 4.8 percent, by weight. |

## النطاقات من المصدر hera-musks

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-musks-fragrance` | `dish_liquid`, `laundry_powder`, `laundry_liquid`, `floor_cleaner`, `glass_cleaner`, `bathroom_cleaner`, `degreaser`, `fabric_softener`, `laundry_fragrance`, `bar_soap` | عطر | Fragrance compound | كل الاستخدامات | w/w | 0.2 | — | 1 | Substance information, use of polycyclic musks in fragrance compounds, PDF page 8 | The concentration of fragrances in detergents and soap ranges from 0.2 to 1%. |

## النطاقات من المصدر hera-protease

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-protease-laundry-liquid` | `laundry_liquid` | إنزيم | Subtilisin (protease) | منظفات منزلية (بصياغة المصدر) | w/w | 0.007 | — | 0.1 | Section 1 Executive summary, PDF page 2 | The Subtilisin concentrations in products typically range between 0.007 % and 0.1 %. |

## النطاقات من المصدر hera-enzymes

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `hera-enzymes-laundry-liquid` | `laundry_liquid` | إنزيم | Amylase, cellulase and lipase | منظفات منزلية (بصياغة المصدر) | w/w | 0.002 | — | 0.09 | Section 1 Substance Characterisation and Usage (A.I.S.E. survey 2003), PDF page 2 | the concentrations in products typically range between 0.002 and 0.09%. |

## النطاقات من المصدر cpdat-chemexpo

| المعرّف | بتنطبق على (* = كل عائلات المجموعة) | الدور | فئة الخامة | الاستخدام | الأساس | الأدنى | المصدر بيذكر | الأقصى | مكانه في المصدر | كلام المصدر |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `cpdat-shampoo-anionic_surfactant-9004-82-4` | `shampoo` | سطحي نشط أنيوني | alpha-Sulfo-omega-(dodecyloxy)poly(oxy-1,2-ethanediyl) sodium salt (9004-82-4) | كل الاستخدامات | w/w | — | 7.5 | 70 | CPDat usage range: Personal care > hair styling and care > shampoo, alpha-Sulfo-omega-(dodecyloxy)poly(oxy-1,2-ethanediyl) sodium salt 9004-82-4, import of 2026-12-04 | 143 reported records in 140 documents from 5 data sources: lowest 0 %, median 7.5 %, highest 70 % (w/w) |
| `cpdat-shampoo-anionic_surfactant-151-21-3` | `shampoo` | سطحي نشط أنيوني | Sodium dodecyl sulfate (151-21-3) | كل الاستخدامات | w/w | — | 7.5 | 10 | CPDat usage range: Personal care > hair styling and care > shampoo, Sodium dodecyl sulfate 151-21-3, import of 2026-12-04 | 115 reported records in 115 documents from 5 data sources: lowest 0 %, median 7.5 %, highest 10 % (w/w) |
| `cpdat-shampoo-amphoteric_surfactant-61789-40-0` | `shampoo` | سطحي نشط أمفوتيري | Cocamidopropyl betaine (61789-40-0) | كل الاستخدامات | w/w | — | 3 | 15 | CPDat usage range: Personal care > hair styling and care > shampoo, Cocamidopropyl betaine 61789-40-0, import of 2026-12-04 | 120 reported records in 116 documents from 5 data sources: lowest 0 %, median 3 %, highest 15 % (w/w) |
| `cpdat-shampoo-electrolyte-7647-14-5` | `shampoo` | ملح (للزوجة) | Sodium chloride (7647-14-5) | كل الاستخدامات | w/w | — | 3.3 | 10 | CPDat usage range: Personal care > hair styling and care > shampoo, Sodium chloride 7647-14-5, import of 2026-12-04 | 22 reported records in 22 documents from 5 data sources: lowest 0 %, median 3.3 %, highest 10 % (w/w) |
| `cpdat-shampoo-ph_adjuster-77-92-9` | `shampoo` | ضابط pH | Citric acid (77-92-9) | كل الاستخدامات | w/w | — | 3 | 10 | CPDat usage range: Personal care > hair styling and care > shampoo, Citric acid 77-92-9, import of 2026-12-04 | 35 reported records in 35 documents from 5 data sources: lowest 0 %, median 3 %, highest 10 % (w/w) |
| `cpdat-shampoo-chelating_agent-64-02-8` | `shampoo` | عامل مخلّب | Ethylenediaminetetraacetic acid tetrasodium salt (64-02-8) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > hair styling and care > shampoo, Ethylenediaminetetraacetic acid tetrasodium salt 64-02-8, import of 2026-12-04 | 18 reported records in 18 documents from 4 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-hand_soap-anionic_surfactant-68585-34-2` | `hand_soap` | سطحي نشط أنيوني | Poly(oxy-1,2-ethanediyl), alpha-sulfo-omega-hydroxy-, C10-16-alkyl ethers, sodium salts (68585-34-2) | كل الاستخدامات | w/w | — | 5 | 50 | CPDat usage range: Personal care > body hygiene > hand soap, Poly(oxy-1,2-ethanediyl), alpha-sulfo-omega-hydroxy-, C10-16-alkyl ethers, sodium salts 68585-34-2, import of 2026-12-04 | 173 reported records in 172 documents from 6 data sources: lowest 0 %, median 5 %, highest 50 % (w/w) |
| `cpdat-hand_soap-anionic_surfactant-151-21-3` | `hand_soap` | سطحي نشط أنيوني | Sodium dodecyl sulfate (151-21-3) | كل الاستخدامات | w/w | — | 5 | 30 | CPDat usage range: Personal care > body hygiene > hand soap, Sodium dodecyl sulfate 151-21-3, import of 2026-12-04 | 79 reported records in 79 documents from 5 data sources: lowest 0 %, median 5 %, highest 30 % (w/w) |
| `cpdat-hand_soap-anionic_surfactant-9004-82-4` | `hand_soap` | سطحي نشط أنيوني | alpha-Sulfo-omega-(dodecyloxy)poly(oxy-1,2-ethanediyl) sodium salt (9004-82-4) | كل الاستخدامات | w/w | — | 5 | 50 | CPDat usage range: Personal care > body hygiene > hand soap, alpha-Sulfo-omega-(dodecyloxy)poly(oxy-1,2-ethanediyl) sodium salt 9004-82-4, import of 2026-12-04 | 48 reported records in 46 documents from 6 data sources: lowest 0 %, median 5 %, highest 50 % (w/w) |
| `cpdat-hand_soap-amphoteric_surfactant-61789-40-0` | `hand_soap` | سطحي نشط أمفوتيري | Cocamidopropyl betaine (61789-40-0) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > body hygiene > hand soap, Cocamidopropyl betaine 61789-40-0, import of 2026-12-04 | 197 reported records in 193 documents from 8 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-hand_soap-electrolyte-7647-14-5` | `hand_soap` | ملح (للزوجة) | Sodium chloride (7647-14-5) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > body hygiene > hand soap, Sodium chloride 7647-14-5, import of 2026-12-04 | 165 reported records in 165 documents from 6 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-hand_soap-humectant-56-81-5` | `hand_soap` | مرطّب | Glycerol (56-81-5) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > body hygiene > hand soap, Glycerol 56-81-5, import of 2026-12-04 | 173 reported records in 169 documents from 11 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-hand_soap-ph_adjuster-77-92-9` | `hand_soap` | ضابط pH | Citric acid (77-92-9) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > body hygiene > hand soap, Citric acid 77-92-9, import of 2026-12-04 | 185 reported records in 185 documents from 4 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-shower_gel-anionic_surfactant-68585-34-2` | `shower_gel` | سطحي نشط أنيوني | Poly(oxy-1,2-ethanediyl), alpha-sulfo-omega-hydroxy-, C10-16-alkyl ethers, sodium salts (68585-34-2) | كل الاستخدامات | w/w | — | 5 | 50 | CPDat usage range: Personal care > body hygiene > body wash, Poly(oxy-1,2-ethanediyl), alpha-sulfo-omega-hydroxy-, C10-16-alkyl ethers, sodium salts 68585-34-2, import of 2026-12-04 | 77 reported records in 77 documents from 6 data sources: lowest 0 %, median 5 %, highest 50 % (w/w) |
| `cpdat-shower_gel-anionic_surfactant-9004-82-4` | `shower_gel` | سطحي نشط أنيوني | alpha-Sulfo-omega-(dodecyloxy)poly(oxy-1,2-ethanediyl) sodium salt (9004-82-4) | كل الاستخدامات | w/w | — | 7.5 | 55 | CPDat usage range: Personal care > body hygiene > body wash, alpha-Sulfo-omega-(dodecyloxy)poly(oxy-1,2-ethanediyl) sodium salt 9004-82-4, import of 2026-12-04 | 63 reported records in 57 documents from 6 data sources: lowest 0 %, median 7.5 %, highest 55 % (w/w) |
| `cpdat-shower_gel-anionic_surfactant-151-21-3` | `shower_gel` | سطحي نشط أنيوني | Sodium dodecyl sulfate (151-21-3) | كل الاستخدامات | w/w | — | 5 | 40 | CPDat usage range: Personal care > body hygiene > body wash, Sodium dodecyl sulfate 151-21-3, import of 2026-12-04 | 56 reported records in 54 documents from 5 data sources: lowest 0 %, median 5 %, highest 40 % (w/w) |
| `cpdat-shower_gel-amphoteric_surfactant-61789-40-0` | `shower_gel` | سطحي نشط أمفوتيري | Cocamidopropyl betaine (61789-40-0) | كل الاستخدامات | w/w | — | 5 | 15 | CPDat usage range: Personal care > body hygiene > body wash, Cocamidopropyl betaine 61789-40-0, import of 2026-12-04 | 143 reported records in 138 documents from 6 data sources: lowest 0 %, median 5 %, highest 15 % (w/w) |
| `cpdat-shower_gel-electrolyte-7647-14-5` | `shower_gel` | ملح (للزوجة) | Sodium chloride (7647-14-5) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > body hygiene > body wash, Sodium chloride 7647-14-5, import of 2026-12-04 | 109 reported records in 109 documents from 5 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-shower_gel-humectant-56-81-5` | `shower_gel` | مرطّب | Glycerol (56-81-5) | كل الاستخدامات | w/w | — | 5 | 20 | CPDat usage range: Personal care > body hygiene > body wash, Glycerol 56-81-5, import of 2026-12-04 | 102 reported records in 98 documents from 6 data sources: lowest 0 %, median 5 %, highest 20 % (w/w) |
| `cpdat-shower_gel-ph_adjuster-77-92-9` | `shower_gel` | ضابط pH | Citric acid (77-92-9) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > body hygiene > body wash, Citric acid 77-92-9, import of 2026-12-04 | 97 reported records in 97 documents from 3 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-face_wash-humectant-56-81-5` | `face_wash` | مرطّب | Glycerol (56-81-5) | كل الاستخدامات | w/w | — | 5 | 50 | CPDat usage range: Personal care > facial cleansing and moisturizing > face wash, Glycerol 56-81-5, import of 2026-12-04 | 33 reported records in 32 documents from 4 data sources: lowest 0 %, median 5 %, highest 50 % (w/w) |
| `cpdat-conditioner-cationic_conditioning_agent-17301-53-0` | `conditioner` | عامل تنعيم كاتيوني | Docosyltrimethylammonium chloride (17301-53-0) | كل الاستخدامات | w/w | — | 3 | 10 | CPDat usage range: Personal care > hair styling and care > hair conditioner, Docosyltrimethylammonium chloride 17301-53-0, import of 2026-12-04 | 32 reported records in 32 documents from 3 data sources: lowest 0 %, median 3 %, highest 10 % (w/w) |
| `cpdat-conditioner-cationic_conditioning_agent-81646-13-1` | `conditioner` | عامل تنعيم كاتيوني | Behentrimonium methosulfate (81646-13-1) | كل الاستخدامات | w/w | — | 3 | 10 | CPDat usage range: Personal care > hair styling and care > hair conditioner, Behentrimonium methosulfate 81646-13-1, import of 2026-12-04 | 23 reported records in 23 documents from 4 data sources: lowest 0 %, median 3 %, highest 10 % (w/w) |
| `cpdat-conditioner-cationic_conditioning_agent-112-02-7` | `conditioner` | عامل تنعيم كاتيوني | Hexadecyl trimethyl ammonium chloride (112-02-7) | كل الاستخدامات | w/w | — | 5 | 29 | CPDat usage range: Personal care > hair styling and care > hair conditioner, Hexadecyl trimethyl ammonium chloride 112-02-7, import of 2026-12-04 | 17 reported records in 15 documents from 4 data sources: lowest 0 %, median 5 %, highest 29 % (w/w) |
| `cpdat-conditioner-thickener-36653-82-4` | `conditioner` | مكثّف | 1-Hexadecanol (36653-82-4) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > hair styling and care > hair conditioner, 1-Hexadecanol 36653-82-4, import of 2026-12-04 | 17 reported records in 17 documents from 3 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-conditioner-thickener-112-92-5` | `conditioner` | مكثّف | 1-Octadecanol (112-92-5) | كل الاستخدامات | w/w | — | 5 | 30 | CPDat usage range: Personal care > hair styling and care > hair conditioner, 1-Octadecanol 112-92-5, import of 2026-12-04 | 16 reported records in 16 documents from 3 data sources: lowest 0 %, median 5 %, highest 30 % (w/w) |
| `cpdat-lotion-humectant-56-81-5` | `lotion` | مرطّب | Glycerol (56-81-5) | كل الاستخدامات | w/w | — | 5 | — | CPDat usage range: Personal care > general moisturizing > hand/body lotion, Glycerol 56-81-5, import of 2026-12-04 | 134 reported records in 133 documents from 7 data sources: lowest 0 %, median 5 %, highest 100 % (w/w) |
| `cpdat-lotion-emollient-9006-65-9` | `lotion` | مطرٍّ (Emollient) | Dimethicone (9006-65-9) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > general moisturizing > hand/body lotion, Dimethicone 9006-65-9, import of 2026-12-04 | 63 reported records in 63 documents from 4 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-lotion-emollient-8042-47-5` | `lotion` | مطرٍّ (Emollient) | White mineral oil, petroleum (8042-47-5) | كل الاستخدامات | w/w | — | 5 | — | CPDat usage range: Personal care > general moisturizing > hand/body lotion, White mineral oil, petroleum 8042-47-5, import of 2026-12-04 | 55 reported records in 55 documents from 5 data sources: lowest 0 %, median 5 %, highest 100 % (w/w) |
| `cpdat-lotion-emulsifier-11099-07-3` | `lotion` | مستحلب | Glyceryl stearate (11099-07-3) | كل الاستخدامات | w/w | — | 5 | — | CPDat usage range: Personal care > general moisturizing > hand/body lotion, Glyceryl stearate 11099-07-3, import of 2026-12-04 | 62 reported records in 60 documents from 3 data sources: lowest 0 %, median 5 %, highest 100 % (w/w) |
| `cpdat-lotion-thickener-36653-82-4` | `lotion` | مكثّف | 1-Hexadecanol (36653-82-4) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > general moisturizing > hand/body lotion, 1-Hexadecanol 36653-82-4, import of 2026-12-04 | 68 reported records in 68 documents from 5 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-lotion-preservative-122-99-6` | `lotion` | حافظ | 2-Phenoxyethanol (122-99-6) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Personal care > general moisturizing > hand/body lotion, 2-Phenoxyethanol 122-99-6, import of 2026-12-04 | 37 reported records in 37 documents from 3 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-face_cream-humectant-56-81-5` | `face_cream` | مرطّب | Glycerol (56-81-5) | كل الاستخدامات | w/w | — | 3.75 | 10 | CPDat usage range: Personal care > facial cleansing and moisturizing > face cream/moisturizer, Glycerol 56-81-5, import of 2026-12-04 | 24 reported records in 24 documents from 5 data sources: lowest 0 %, median 3.75 %, highest 10 % (w/w) |
| `cpdat-laundry_powder_laundry_liquid-anionic_surfactant-68081-81-2` | `laundry_powder`, `laundry_liquid` | سطحي نشط أنيوني | Benzenesulfonic acid, mono-C10-16-alkyl derivs., sodium salts (68081-81-2) | كل الاستخدامات | w/w | 1 | 3 | 30 | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > laundry detergent, Benzenesulfonic acid, mono-C10-16-alkyl derivs., sodium salts 68081-81-2, import of 2026-12-04 | 230 reported records in 222 documents from 4 data sources: lowest 1 %, median 3 %, highest 30 % (w/w) |
| `cpdat-laundry_powder_laundry_liquid-anionic_surfactant-68584-22-5` | `laundry_powder`, `laundry_liquid` | سطحي نشط أنيوني | (C10-C16) Alkylbenzenesulfonic acid (68584-22-5) | كل الاستخدامات | w/w | — | 3 | 30 | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > laundry detergent, (C10-C16) Alkylbenzenesulfonic acid 68584-22-5, import of 2026-12-04 | 79 reported records in 58 documents from 5 data sources: lowest 0 %, median 3 %, highest 30 % (w/w) |
| `cpdat-laundry_powder_laundry_liquid-nonionic_surfactant-68131-39-5` | `laundry_powder`, `laundry_liquid` | سطحي نشط غير أيوني | Alcohols, C12-15, ethoxylated (68131-39-5) | كل الاستخدامات | w/w | — | 17.5 | 70 | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > laundry detergent, Alcohols, C12-15, ethoxylated 68131-39-5, import of 2026-12-04 | 284 reported records in 191 documents from 4 data sources: lowest 0 %, median 17.5 %, highest 70 % (w/w) |
| `cpdat-laundry_powder-builder-497-19-8` | `laundry_powder` | مادة بنّاءة | Carbonic acid sodium salt (1:2) (497-19-8) | كل الاستخدامات | w/w | — | 3 | — | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > laundry detergent, Carbonic acid sodium salt (1:2) 497-19-8, import of 2026-12-04 | 335 reported records in 252 documents from 8 data sources: lowest 0 %, median 3 %, highest 100 % (w/w) |
| `cpdat-laundry_powder-builder-1344-09-8` | `laundry_powder` | مادة بنّاءة | Sodium silicate (1344-09-8) | كل الاستخدامات | w/w | — | 3 | — | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > laundry detergent, Sodium silicate 1344-09-8, import of 2026-12-04 | 45 reported records in 34 documents from 6 data sources: lowest 0 %, median 3 %, highest 100 % (w/w) |
| `cpdat-laundry_liquid-enzyme-9014-01-1` | `laundry_liquid` | إنزيم | Subtilisin (9014-01-1) | كل الاستخدامات | w/w | — | 0.55 | 50 | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > laundry detergent, Subtilisin 9014-01-1, import of 2026-12-04 | 77 reported records in 70 documents from 8 data sources: lowest 0 %, median 0.55 %, highest 50 % (w/w) |
| `cpdat-dish_liquid-anionic_surfactant-151-21-3` | `dish_liquid` | سطحي نشط أنيوني | Sodium dodecyl sulfate (151-21-3) | كل الاستخدامات | w/w | — | 3 | 50 | CPDat usage range: Cleaning products and household care > dishwasher and dishes > dish soap, Sodium dodecyl sulfate 151-21-3, import of 2026-12-04 | 48 reported records in 48 documents from 8 data sources: lowest 0 %, median 3 %, highest 50 % (w/w) |
| `cpdat-dish_liquid-anionic_surfactant-68081-81-2` | `dish_liquid` | سطحي نشط أنيوني | Benzenesulfonic acid, mono-C10-16-alkyl derivs., sodium salts (68081-81-2) | كل الاستخدامات | w/w | 0.5 | 5 | 30 | CPDat usage range: Cleaning products and household care > dishwasher and dishes > dish soap, Benzenesulfonic acid, mono-C10-16-alkyl derivs., sodium salts 68081-81-2, import of 2026-12-04 | 34 reported records in 34 documents from 2 data sources: lowest 0.5 %, median 5 %, highest 30 % (w/w) |
| `cpdat-dish_liquid-anionic_surfactant-68585-47-7` | `dish_liquid` | سطحي نشط أنيوني | Sulfuric acid, mono-C10-16-alkyl esters, sodium salts (68585-47-7) | كل الاستخدامات | w/w | — | 7.5 | 20 | CPDat usage range: Cleaning products and household care > dishwasher and dishes > dish soap, Sulfuric acid, mono-C10-16-alkyl esters, sodium salts 68585-47-7, import of 2026-12-04 | 34 reported records in 34 documents from 4 data sources: lowest 0 %, median 7.5 %, highest 20 % (w/w) |
| `cpdat-dish_liquid-anionic_surfactant-68585-34-2` | `dish_liquid` | سطحي نشط أنيوني | Poly(oxy-1,2-ethanediyl), alpha-sulfo-omega-hydroxy-, C10-16-alkyl ethers, sodium salts (68585-34-2) | كل الاستخدامات | w/w | — | 5 | 50 | CPDat usage range: Cleaning products and household care > dishwasher and dishes > dish soap, Poly(oxy-1,2-ethanediyl), alpha-sulfo-omega-hydroxy-, C10-16-alkyl ethers, sodium salts 68585-34-2, import of 2026-12-04 | 28 reported records in 28 documents from 3 data sources: lowest 0 %, median 5 %, highest 50 % (w/w) |
| `cpdat-dish_liquid-electrolyte-7647-14-5` | `dish_liquid` | ملح (للزوجة) | Sodium chloride (7647-14-5) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Cleaning products and household care > dishwasher and dishes > dish soap, Sodium chloride 7647-14-5, import of 2026-12-04 | 26 reported records in 26 documents from 3 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-dish_liquid-ph_adjuster-77-92-9` | `dish_liquid` | ضابط pH | Citric acid (77-92-9) | كل الاستخدامات | w/w | — | 5 | 10 | CPDat usage range: Cleaning products and household care > dishwasher and dishes > dish soap, Citric acid 77-92-9, import of 2026-12-04 | 28 reported records in 28 documents from 3 data sources: lowest 0 %, median 5 %, highest 10 % (w/w) |
| `cpdat-fabric_softener-cationic_conditioning_agent-67846-68-8` | `fabric_softener` | عامل تنعيم كاتيوني | Dimethylbis(2-((1-oxooctadecyl)oxy)ethyl)ammonium chloride (67846-68-8) | كل الاستخدامات | w/w | 1 | 7.5 | 30 | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > fabric softener, Dimethylbis(2-((1-oxooctadecyl)oxy)ethyl)ammonium chloride 67846-68-8, import of 2026-12-04 | 25 reported records in 15 documents from 1 data sources: lowest 1 %, median 7.5 %, highest 30 % (w/w) |
| `cpdat-fabric_softener-cationic_conditioning_agent-157905-74-3` | `fabric_softener` | عامل تنعيم كاتيوني | Ethanaminium, 2-hydroxy-N,N-bis(2-hydroxyethyl)-N-methyl-, esters with C16-18 and C18-unsatd. fatty acids, Me sulfates (salts) (157905-74-3) | كل الاستخدامات | w/w | 1 | 5 | 30 | CPDat usage range: Cleaning products and household care > laundry and fabric treatment > fabric softener, Ethanaminium, 2-hydroxy-N,N-bis(2-hydroxyethyl)-N-methyl-, esters with C16-18 and C18-unsatd. fatty acids, Me sulfates (salts) 157905-74-3, import of 2026-12-04 | 17 reported records in 17 documents from 2 data sources: lowest 1 %, median 5 %, highest 30 % (w/w) |
| `cpdat-glass_cleaner-solvent-111-76-2` | `glass_cleaner` | مذيب | 2-Butoxyethanol (111-76-2) | كل الاستخدامات | w/w | — | 2.5 | 30 | CPDat usage range: Cleaning products and household care > general household cleaning > glass cleaner, 2-Butoxyethanol 111-76-2, import of 2026-12-04 | 115 reported records in 111 documents from 5 data sources: lowest 0 %, median 2.5 %, highest 30 % (w/w) |
| `cpdat-glass_cleaner-solvent-67-63-0` | `glass_cleaner` | مذيب | Isopropanol (67-63-0) | كل الاستخدامات | w/w | — | 4.5 | — | CPDat usage range: Cleaning products and household care > general household cleaning > glass cleaner, Isopropanol 67-63-0, import of 2026-12-04 | 79 reported records in 75 documents from 5 data sources: lowest 0 %, median 4.5 %, highest 100 % (w/w) |
| `cpdat-glass_cleaner-solvent-64-17-5` | `glass_cleaner` | مذيب | Ethanol (64-17-5) | كل الاستخدامات | w/w | — | 3 | 30 | CPDat usage range: Cleaning products and household care > general household cleaning > glass cleaner, Ethanol 64-17-5, import of 2026-12-04 | 45 reported records in 36 documents from 9 data sources: lowest 0 %, median 3 %, highest 30 % (w/w) |
| `cpdat-bathroom_cleaner-acid-7647-01-0` | `bathroom_cleaner` | حمض | Hydrochloric acid (7647-01-0) | كل الاستخدامات | w/w | — | 7.5 | — | CPDat usage range: Cleaning products and household care > bathroom > bathroom cleaner, Hydrochloric acid 7647-01-0, import of 2026-12-04 | 69 reported records in 67 documents from 10 data sources: lowest 0 %, median 7.5 %, highest 100 % (w/w) |
| `cpdat-bathroom_cleaner-acid-77-92-9` | `bathroom_cleaner` | حمض | Citric acid (77-92-9) | كل الاستخدامات | w/w | — | 3 | 60 | CPDat usage range: Cleaning products and household care > bathroom > bathroom cleaner, Citric acid 77-92-9, import of 2026-12-04 | 60 reported records in 56 documents from 11 data sources: lowest 0 %, median 3 %, highest 60 % (w/w) |
| `cpdat-bathroom_cleaner-acid-79-14-1` | `bathroom_cleaner` | حمض | Glycolic acid (79-14-1) | كل الاستخدامات | w/w | — | 3 | 30 | CPDat usage range: Cleaning products and household care > bathroom > bathroom cleaner, Glycolic acid 79-14-1, import of 2026-12-04 | 34 reported records in 32 documents from 9 data sources: lowest 0 %, median 3 %, highest 30 % (w/w) |
| `cpdat-bathroom_cleaner-anionic_surfactant-25155-30-0` | `bathroom_cleaner` | سطحي نشط أنيوني | Sodium dodecylbenzenesulfonate (25155-30-0) | كل الاستخدامات | w/w | 1 | 22.5 | 70 | CPDat usage range: Cleaning products and household care > bathroom > bathroom cleaner, Sodium dodecylbenzenesulfonate 25155-30-0, import of 2026-12-04 | 48 reported records in 48 documents from 6 data sources: lowest 1 %, median 22.5 %, highest 70 % (w/w) |
| `cpdat-chlorine_bleach-chlorine_active-7681-52-9` | `chlorine_bleach` | مصدر الكلور (كلور فعال) | Sodium hypochlorite (7681-52-9) | كل الاستخدامات | w/w | — | 5.25 | 79 | CPDat usage range: Cleaning products and household care > general household cleaning > bleach, Sodium hypochlorite 7681-52-9, import of 2026-12-04 | 155 reported records in 136 documents from 9 data sources: lowest 0 %, median 5.25 %, highest 79 % (w/w) |
| `cpdat-chlorine_bleach-alkali-1310-73-2` | `chlorine_bleach` | قلوي | Sodium hydroxide (1310-73-2) | كل الاستخدامات | w/w | — | 0.55 | — | CPDat usage range: Cleaning products and household care > general household cleaning > bleach, Sodium hydroxide 1310-73-2, import of 2026-12-04 | 71 reported records in 67 documents from 7 data sources: lowest 0 %, median 0.55 %, highest 100 % (w/w) |
| `cpdat-quat_disinfectant-quaternary_active-68424-85-1` | `quat_disinfectant` | كواترنري أمونيوم (مادة مطهرة فعالة) | C12-16-Alkylbenzyldimethylammonium chlorides (68424-85-1) | كل الاستخدامات | w/w | — | 0.55 | 10 | CPDat usage range: Cleaning products and household care > general household cleaning > disinfectant, C12-16-Alkylbenzyldimethylammonium chlorides 68424-85-1, import of 2026-12-04 | 129 reported records in 124 documents from 8 data sources: lowest 0 %, median 0.55 %, highest 10 % (w/w) |
| `cpdat-quat_disinfectant-quaternary_active-7173-51-5` | `quat_disinfectant` | كواترنري أمونيوم (مادة مطهرة فعالة) | Didecyldimethylammonium chloride (7173-51-5) | كل الاستخدامات | w/w | 0.015 | 0.682 | 22 | CPDat usage range: Cleaning products and household care > general household cleaning > disinfectant, Didecyldimethylammonium chloride 7173-51-5, import of 2026-12-04 | 24 reported records in 24 documents from 5 data sources: lowest 0.015 %, median 0.682 %, highest 22 % (w/w) |
| `cpdat-quat_disinfectant-quaternary_active-68391-01-5` | `quat_disinfectant` | كواترنري أمونيوم (مادة مطهرة فعالة) | Benzyl-C12-18-alkyldimethylammonium chlorides (68391-01-5) | كل الاستخدامات | w/w | 0.05 | 0.145 | 1 | CPDat usage range: Cleaning products and household care > general household cleaning > disinfectant, Benzyl-C12-18-alkyldimethylammonium chlorides 68391-01-5, import of 2026-12-04 | 20 reported records in 15 documents from 4 data sources: lowest 0.05 %, median 0.145 %, highest 1 % (w/w) |
| `cpdat-quat_disinfectant-nonionic_surfactant-132778-08-6` | `quat_disinfectant` | سطحي نشط غير أيوني | D-Glucopyranose, oligomeric, C9-11-alkyl glycosides (132778-08-6) | كل الاستخدامات | w/w | 0.1 | 1 | 25 | CPDat usage range: Cleaning products and household care > general household cleaning > disinfectant, D-Glucopyranose, oligomeric, C9-11-alkyl glycosides 132778-08-6, import of 2026-12-04 | 41 reported records in 41 documents from 3 data sources: lowest 0.1 %, median 1 %, highest 25 % (w/w) |
| `cpdat-quat_disinfectant-chelating_agent-64-02-8` | `quat_disinfectant` | عامل مخلّب | Ethylenediaminetetraacetic acid tetrasodium salt (64-02-8) | كل الاستخدامات | w/w | 0.03 | 3 | — | CPDat usage range: Cleaning products and household care > general household cleaning > disinfectant, Ethylenediaminetetraacetic acid tetrasodium salt 64-02-8, import of 2026-12-04 | 30 reported records in 30 documents from 6 data sources: lowest 0.03 %, median 3 %, highest 100 % (w/w) |

## تركيبات البداية المنشورة

### WHO handrub formulation 1 (ethanol) (`who_handrub_formulation_1`)

- العائلة: `alcohol_disinfectant` — الأساس: v/v — قابلة للاستيراد كمسودة: لأ (volume_basis)
- المصدر: `who-handrub-guide` — Part A, Formulation 1 final concentrations (p.4) and method for 10-litre preparations — مرجع علمي
- كلام المصدر: Final concentrations: Ethanol 80% (v/v), Glycerol 1.45% (v/v), Hydrogen peroxide 0.125% (v/v)
  - كحول (مادة مطهرة فعالة) (Ethanol): 80
  - مرطّب (Glycerol): 1.45
  - ماء (Water (sterile distilled or boiled and cooled)): الباقي
  - Hydrogen peroxide: 0.125 v/v — The registry has no role for it; the WHO guide uses it to inactivate contaminating bacterial spores in the solution.
- ملاحظة: Quantities are volume percent of the final product: they are not additive (alcohol and water contract on mixing) so this is not a %w/w formula and cannot be imported into the editor without densities. Pharmacopoeial-grade reagents; perfumes and dyes are not recommended by WHO.

### WHO handrub formulation 2 (isopropyl alcohol) (`who_handrub_formulation_2`)

- العائلة: `alcohol_disinfectant` — الأساس: v/v — قابلة للاستيراد كمسودة: لأ (volume_basis)
- المصدر: `who-handrub-guide` — Part A, Formulation 2 final concentrations (p.4) and method for 10-litre preparations — مرجع علمي
- كلام المصدر: Final concentrations: Isopropyl alcohol 75% (v/v), Glycerol 1.45% (v/v), Hydrogen peroxide 0.125% (v/v)
  - كحول (مادة مطهرة فعالة) (Isopropyl alcohol): 75
  - مرطّب (Glycerol): 1.45
  - ماء (Water (sterile distilled or boiled and cooled)): الباقي
  - Hydrogen peroxide: 0.125 v/v — The registry has no role for it; the WHO guide uses it to inactivate contaminating bacterial spores in the solution.
- ملاحظة: Quantities are volume percent of the final product: they are not additive (alcohol and water contract on mixing) so this is not a %w/w formula and cannot be imported into the editor without densities. Pharmacopoeial-grade reagents; perfumes and dyes are not recommended by WHO.

