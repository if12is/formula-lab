# سجل مصادر نقاط البداية (SP-1)

كل رقم هنا اتقرا فعلًا من مصدر اتفتح في الجلسة، ومعاه مكانه في المصدر وكلام المصدر نفسه ودرجة ثقة من L1 لـ L6. مفيش رقم من الذاكرة أو التقدير. الملف ده بيتولّد من ملف بيانات المحرك (`php artisan starting-points:export`) واختبار بيتأكد إنه محدّث. كل ده اقتراحات: مفيش تركيبة اتعتمدت ولا اتحققت.

## التغطية الحقيقية لكل عائلة

عدد أدوار القالب اللي ليها نطاق بمصدر من إجمالي أدوار القالب. الأدوار اللي مفيش لها نطاق بتفضل «مفيش نطاق بمصدر لسه» وفي ملف المهام.

| العائلة | أدوار بنطاق | أدوار مفيش لها نطاق بمصدر | نطاقات مسجلة (كل الأدوار) | تركيبة بمصدر |
| --- | --- | --- | --- | --- |
| سائل أطباق (`dish_liquid`) | 0 / 8 | ماء, سطحي نشط أنيوني, سطحي نشط أمفوتيري, ملح (للزوجة), ضابط pH, حافظ, عطر, ملوّن | 0 | مفيش |
| مسحوق غسيل (`laundry_powder`) | 0 / 6 | سطحي نشط أنيوني, سطحي نشط غير أيوني, مادة بنّاءة, مالئ, عطر, ملوّن | 0 | مفيش |
| سائل غسيل ملابس (`laundry_liquid`) | 0 / 8 | ماء, سطحي نشط أنيوني, سطحي نشط غير أيوني, إنزيم, ضابط pH, حافظ, عطر, ملوّن | 0 | مفيش |
| منظف أرضيات (`floor_cleaner`) | 0 / 8 | ماء, سطحي نشط غير أيوني, سطحي نشط أنيوني, مذيب, ضابط pH, حافظ, عطر, ملوّن | 0 | مفيش |
| منظف زجاج (`glass_cleaner`) | 0 / 6 | ماء, مذيب, سطحي نشط غير أيوني, ضابط pH, عطر, ملوّن | 0 | مفيش |
| منظف حمامات (`bathroom_cleaner`) | 0 / 7 | ماء, حمض, سطحي نشط غير أيوني, سطحي نشط أنيوني, مكثّف, عطر, ملوّن | 0 | مفيش |
| مزيل دهون (`degreaser`) | 0 / 7 | ماء, قلوي, مذيب, سطحي نشط غير أيوني, عامل مخلّب, عطر, ملوّن | 0 | مفيش |
| منعم أقمشة (`fabric_softener`) | 0 / 6 | ماء, عامل تنعيم كاتيوني, مكثّف, حافظ, عطر, ملوّن | 0 | مفيش |
| معطر غسيل (`laundry_fragrance`) | 0 / 5 | ماء, عطر, سطحي نشط غير أيوني, حافظ, ملوّن | 0 | مفيش |
| شامبو (`shampoo`) | 1 / 9 | ماء, سطحي نشط أنيوني, سطحي نشط أمفوتيري, ملح (للزوجة), ضابط pH, عامل مخلّب, عطر, ملوّن | 17 | مفيش |
| بلسم (`conditioner`) | 2 / 7 | ماء, مكثّف, ضابط pH, عطر, ملوّن | 23 | مفيش |
| صابون يد سائل (`hand_soap`) | 1 / 9 | ماء, سطحي نشط أنيوني, سطحي نشط أمفوتيري, ملح (للزوجة), مرطّب, ضابط pH, عطر, ملوّن | 17 | مفيش |
| شاور جل (`shower_gel`) | 1 / 9 | ماء, سطحي نشط أنيوني, سطحي نشط أمفوتيري, ملح (للزوجة), مرطّب, ضابط pH, عطر, ملوّن | 17 | مفيش |
| صابون بار (`bar_soap`) | 0 / 5 | زيت دهني, قلوي, ماء, عطر, ملوّن | 17 | مفيش |
| غسول وجه (`face_wash`) | 1 / 8 | ماء, سطحي نشط أنيوني, سطحي نشط أمفوتيري, مرطّب, مكثّف, ضابط pH, عطر | 17 | مفيش |
| مطهر كحولي (`alcohol_disinfectant`) | 2 / 5 | ماء, عطر, ملوّن | 4 | أيوه |
| مطهر كواترنري (`quat_disinfectant`) | 0 / 6 | ماء, كواترنري أمونيوم (مادة مطهرة فعالة), سطحي نشط غير أيوني, عامل مخلّب, عطر, ملوّن | 0 | مفيش |
| معطر جو رشاش (`room_spray`) | 0 / 5 | ماء, عطر, سطحي نشط غير أيوني, حافظ, ملوّن | 0 | مفيش |
| معطر جو إيروسول (`aerosol_air_freshener`) | 0 / 3 | مذيب, عطر, الغاز الدافع (للإيروسول) | 0 | مفيش |
| ريد ديفيوزر / زيت فواحة (`reed_diffuser`) | 0 / 3 | مذيب, عطر, ملوّن | 0 | مفيش |
| شموع وواكس ميلت (`candle_wax_melt`) | 0 / 3 | شمع, عطر, ملوّن | 0 | مفيش |
| معطر جل (`gel_air_freshener`) | 0 / 5 | ماء, عطر, مادة التجليل, حافظ, ملوّن | 0 | مفيش |
| معطر سيارة (`car_air_freshener`) | 0 / 3 | مذيب, عطر, ملوّن | 0 | مفيش |
| معطر مفارش ومنسوجات (`fabric_air_freshener`) | 0 / 4 | ماء, عطر, سطحي نشط غير أيوني, حافظ | 0 | مفيش |
| لوشن (`lotion`) | 1 / 7 | ماء, مطرٍّ (Emollient), مستحلب, مرطّب, مكثّف, عطر | 22 | مفيش |
| كريم (`cream`) | 0 / 0 | — | 22 | مفيش |
| كريم وش (`face_cream`) | 2 / 9 | ماء, مطرٍّ (Emollient), مانع للفقد (Occlusive), مستحلب, مرطّب, مكثّف, عطر | 22 | مفيش |
| بودي بتر (`body_butter`) | 1 / 7 | مطرٍّ (Emollient), مانع للفقد (Occlusive), مستحلب, ماء, مرطّب, عطر | 22 | مفيش |
| جل مرطب (`moisturising_gel`) | 2 / 7 | ماء, مرطّب, مكثّف, ضابط pH, عطر | 22 | مفيش |
| كريم يد (`hand_cream`) | 1 / 8 | ماء, مطرٍّ (Emollient), مانع للفقد (Occlusive), مستحلب, مرطّب, مكثّف, عطر | 22 | مفيش |
| مرطب شعر (`hair_moisturiser`) | 2 / 8 | ماء, مطرٍّ (Emollient), مستحلب, مرطّب, مكثّف, عطر | 28 | مفيش |
| واقي شمس (`sunscreen`) | 0 / 0 | — | 46 | مفيش |
| ماسك (`mask`) | 0 / 0 | — | 22 | مفيش |
| كريم تنظيف (`cleansing_cream`) | 0 / 0 | — | 22 | مفيش |
| رغوة تنظيف (`cleansing_foam`) | 0 / 0 | — | 22 | مفيش |

## المصادر

| المعرّف | العنوان | الرابط | اتقرا في | الثقة |
| --- | --- | --- | --- | --- |
| `cosing-annex-v` | CosIng (European Commission), Annex V of Regulation (EC) No 1223/2009: list of preservatives allowed in cosmetic products (export-csv, last update 13/11/2026) | https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/V/export-csv | 2026-12-04 | قاعدة بيانات تنظيمية |
| `cosing-annex-iii` | CosIng (European Commission), Annex III of Regulation (EC) No 1223/2009: substances restricted in cosmetic products (export-csv, last update 13/11/2026) | https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/III/export-csv | 2026-12-04 | قاعدة بيانات تنظيمية |
| `cosing-annex-vi` | CosIng (European Commission), Annex VI of Regulation (EC) No 1223/2009: UV filters allowed in cosmetic products (export-csv, last update 13/11/2026) | https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/VI/export-csv | 2026-12-04 | قاعدة بيانات تنظيمية |
| `who-handrub-guide` | Guide to Local Production: WHO-recommended Handrub Formulations (revised April 2010) | https://www.who.int/docs/default-source/documents/guidelines/guide-to-local-production.pdf?sfvrsn=357b4129_4 | 2026-12-04 | مرجع علمي |
| `oiml-r22` | OIML R 22 (1975), International alcoholometric tables (used by the engine to convert % v/v to % w/w at 20 C) | https://www.oiml.org/en/files/pdf_r/r022-e75.pdf | 2026-11-21 | مواصفة قياسية |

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

