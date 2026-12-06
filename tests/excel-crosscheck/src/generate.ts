/**
 * Workbook generators. They do not import the engine (independence):
 *   node tests/excel-crosscheck/src/generate.ts            -> writes template/*.xlsx
 * and are imported by the Vitest suite for the pilot workbook.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { caseSheet, type SpecRow } from './build-case.ts';
import { templateKeys } from './layout.ts';
import { PILOT_CASES } from './pilot-cases.ts';
import { buildXlsx, type SheetSpec } from './xlsx-write.ts';

export function pilotWorkbook(): Buffer {
  return buildXlsx(PILOT_CASES.map((c) => caseSheet(c.sheet, c.name, c.rows)));
}

const INSTRUCTIONS: string[] = [
  'Formula Lab - ملف المراجعة المستقلة للحسابات (T-03)',
  '',
  'الهدف: انت بتحسب نفس الحالة في Excel بمعادلاتك انت (من غير ما تبص على نتايج البرنامج)، والبرنامج بيقارن أرقامه بأرقامك. المطلوب إن الفرق = صفر بعد التقريب.',
  '',
  'الخطوات:',
  '1) انسخ ورقة "قالب" (كليك يمين > Move or Copy > Create a copy) لكل حالة، وغيّر اسم الورقة (من غير رموز خاصة، أقل من 31 حرف). متغيّرش الخلية A1 ولا عمود key.',
  '2) املا الخلايا الصفرا (مدخلات in.*) بأرقام الحالة. القيم اللي مش محتاجها سيبها فاضية: الصفوف الفاضية بتتجاهل.',
  '3) في الخلايا الزرقا (نتايج out.*) اكتب معادلة Excel حقيقية (تبدأ بـ =) من مدخلاتك. ممنوع تكتب رقم جاهز: الملف بيترفض لو النتيجة قيمة مكتوبة بإيدك.',
  '4) لو عايز تربط نتيجة بمدخل (مثلا تكلفة المنتج/كجم في تكلفة الوحدة) اكتب معادلة في خلية المدخل تشاور على خلية النتيجة. البرنامج بيقرا قيمة المدخل المحسوبة.',
  '5) متستخدمش ROUND في المعادلات. التقريب بيتعمل مرة واحدة عند المقارنة (قاعدة موحدة، اقرا README).',
  '6) احفظ الملف بصيغة xlsx من Excel (عشان القيم المحسوبة تتخزن) وحطه في فولدر tests/excel-crosscheck/chemist-inbox.',
  '7) شغّل: pnpm test:crosscheck. التقرير بيتكتب في tests/excel-crosscheck/out/.',
  '',
  'مجموعات الحسابات (كل مجموعة تشتغل لما مدخلاتها تكتمل ونتايجها تتكتب):',
  '- التركيبة: مجموع النسب، وزن كل خامة في الدفعة، مجموع الأوزان، تكلفة الخامات/كجم.',
  '- التكلفة الصافية: التكلفة/كجم بعد الهالك = التكلفة ÷ (1 − الهالك/100).',
  '- تكلفة الوحدة: المنتج (التعبئة × التكلفة/كجم) + التغليف (السعر × الكمية ÷ (1 − الرفض/100)) + التحويل (عمالة: السعر × دقائق الدفعة ÷ وحدات الدفعة، وطاقة: السعر × الكمية للوحدة). الجودة والتسجيل والتكاليف لمرة واحدة = صفر صراحةً في هذه النسخة.',
  '- سلّم السعر: تكلفة الوحدة → هامش المصنع → + التوزيع → هامش الجملة → هامش التجزئة → + الضريبة. الأساس إما markup_on_cost (التكلفة × (1+هامش/100)) أو margin_on_price (التكلفة ÷ (1−هامش/100)).',
  '- السعر بالهامش: التكلفة ÷ (1 − الهامش/100).',
  '- تحويل الوحدات: كجم↔جم، لتر↔مل، كتلة↔حجم بالكثافة (جم/مل).',
  '',
  'مهم: كل الأرقام اللي في ورقة "مثال" وهمية لاختبار الأداة فقط، مش بيانات سوق ولا مواصفات.',
  'مصطلحات القيم (مدخل in / نتيجة out) موجودة في عمود D. التفاصيل الكاملة في tests/excel-crosscheck/README.md.',
];

export function instructionsSheet(): SheetSpec {
  return {
    name: 'تعليمات',
    rows: INSTRUCTIONS.map((t, i) => [{ value: t, style: i === 0 ? ('title' as const) : ('note' as const) }]),
    colWidths: [140],
    rtl: true,
  };
}

/** The template sheet: every key, all inputs and outputs EMPTY, ready for the chemist. */
export function templateSheet(name = 'قالب'): SheetSpec {
  const rows: SpecRow[] = [];
  let group = '';
  const titles: Record<string, string> = {
    formula: 'التركيبة والتكلفة/كجم', net: 'التكلفة الصافية بعد الهالك', unit: 'تكلفة الوحدة', waterfall: 'سلّم السعر', margin: 'السعر بالهامش', conv: 'تحويل الوحدات',
  };
  for (const d of templateKeys()) {
    if (d.group !== group) {
      group = d.group;
      rows.push({ key: '', label: titles[group] ?? group });
    }
    rows.push({ key: d.key, label: d.label, kind: d.kind, value: null });
  }
  return caseSheet(name, 'اكتب اسم الحالة هنا', rows);
}

export function templateWorkbook(): Buffer {
  return buildXlsx([instructionsSheet(), templateSheet()]);
}

/** Example workbook for the chemist: the pilot cases (live formulas) plus the instructions. */
export function exampleWorkbook(): Buffer {
  return buildXlsx([instructionsSheet(), ...PILOT_CASES.map((c) => caseSheet(c.sheet, c.name, c.rows))]);
}

const here = dirname(fileURLToPath(import.meta.url));
if (process.argv[1] !== undefined && fileURLToPath(import.meta.url) === process.argv[1]) {
  const dir = join(here, '..', 'template');
  mkdirSync(dir, { recursive: true });
  writeFileSync(join(dir, 'FormulaLab-CrossCheck-Template.xlsx'), templateWorkbook());
  writeFileSync(join(dir, 'FormulaLab-CrossCheck-Example.xlsx'), exampleWorkbook());
  console.log(`wrote template and example to ${dir}`);
}
