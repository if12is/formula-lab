/**
 * A scripted stand-in for the model provider, for the e2e run only (P-08, P-10): no key exists, so the Laravel server is pointed here with
 * ANTHROPIC_BASE_URL. It answers POST /v1/messages like the Messages API does and remembers every request body, so a spec can assert what the
 * app really sent (temperature, cache breakpoints, strict tools, and that no formula reached it without consent).
 *
 *   a question  -> a calculate_formula tool call (a made-up formula id: the engine never has to run)
 *   tool result -> a text reply that says whether the tool was refused (it holds no digit, so the number guard has nothing to reject)
 *   a question holding P07-E2E (P-07) -> extract_formulation_intent, then optimize_tier, then a reply whose only figure is the cost the tool returned;
 *                           holding P07-ASK -> extract_formulation_intent with only what that question states, then a reply that asks for what is missing
 *   a question holding S08-CHIPS <uuid> (S-08) -> calculate_formula for that saved version, then a reply with no figure in it (the numbers reach the person as chips)
 *   a forced report_shipping_document call (P-12) -> the invented invoice of apps/api/tests/fixtures/shipping/sample-invoice.pdf, every value with its quote
 *   GET /__requests (all bodies so far), DELETE /__requests (forget them)
 */
import { createServer } from 'node:http';

const port = Number(process.argv[2] ?? 8002);
const requests = [];

const text = (value) => ({ content: [{ type: 'text', text: value }], stop_reason: 'end_turn' });
const usage = { input_tokens: 40, output_tokens: 10, cache_creation_input_tokens: 0, cache_read_input_tokens: 0 };

/** The latest thing the person typed (a plain string message, as opposed to tool results). */
const typed = (body) => [...(body.messages ?? [])].reverse().find((message) => message.role === 'user' && typeof message.content === 'string')?.content ?? '';

const toolUse = (id, name, input) => ({ content: [{ type: 'tool_use', id, name, input }], stop_reason: 'tool_use' });

// P-07: what a model would send for the request in the question. The stub holds no number of its own beyond what the question says.
const FULL_INTENT = {
  productFamily: 'shampoo', tier: 'economy', targetPriceEGP: '75', targetPricePer: 'unit', packFillKg: '2', marginBasis: 'markup_on_cost',
  factoryMarginPct: '20', wholesalerMarginPct: '10', retailerMarginPct: '10', distributionCostPerUnit: '0', nonFormulaCostPerUnit: '5', formulaCode: 'P07-E2E',
  quotes: { productFamily: 'شامبو', tier: 'اقتصادي', targetPrice: '75 جنيه للعبوة', marginBasis: 'على التكلفة', formulaCode: 'P07-E2E' },
};
const PARTIAL_INTENT = { productFamily: 'shampoo', tier: 'economy', targetPriceEGP: '35', quotes: { productFamily: 'شامبو', tier: 'اقتصادي', targetPrice: '35 جنيه' } };

function formulation(body, results) {
  const question = typed(body);
  if (!question.includes('P07-E2E') && !question.includes('P07-ASK')) {
    return null;
  }
  if (results.length === 0) {
    return toolUse('toolu_p07_intent', 'extract_formulation_intent', question.includes('P07-ASK') ? PARTIAL_INTENT : FULL_INTENT);
  }
  const done = results.at(-1);
  const content = JSON.parse(typeof done.content === 'string' ? done.content : '{}');
  if (done.tool_use_id === 'toolu_p07_intent' && content.ok === true) {
    return toolUse('toolu_p07_optimize', 'optimize_tier', { productType: 'shampoo', tier: 'economy' });
  }
  if (done.tool_use_id === 'toolu_p07_intent') {
    return text('محتاج منك الناقص قبل ما أحسب: السعر للعبوة ولا للكيلو؟ ومحتاج وزن العبوة والهوامش.');
  }

  return text(content.ok === true
    ? `طلعت تركيبة تكلفتها ${content.data.costPerKg} جنيه للكيلو. القرار ليك في الحفظ.`
    : 'ماقدرتش أوصل لتركيبة بالمدخلات دي.');
}

// P-12: what a model would read from the TEST-FIXTURE invoice (invented data); each quote is a line of its text layer, as printed.
const field = (value, quote, confidence = 'high') => ({ value, quote, page: 1, readingConfidence: confidence });
const INVOICE_ROW = (name, qty, price) => `${name.padEnd(29)}${qty.padEnd(9)}kg     ${price}`;
const INVOICE_LINE = (name, qty, price) => ({
  material: field(name, INVOICE_ROW(name, qty, price)), quantity: field(qty, INVOICE_ROW(name, qty, price)), unit: field('kg', INVOICE_ROW(name, qty, price)),
  unitPrice: field(price, INVOICE_ROW(name, qty, price)), packages: field(null, null),
});
const INVOICE_CHARGE = (type, amount, row) => ({ type: field(type, row), amount: field(amount, row), currency: field('USD', row) });
const SHIPPING_INVOICE = {
  documentKind: 'commercial_invoice',
  header: {
    reference: field('INV-2026-0457', 'Invoice No: INV-2026-0457'), supplierName: field('Delta Chemicals Co', 'Seller: Delta Chemicals Co'),
    shipmentDate: field('2026-11-15', 'Date: 2026-11-15'), currency: field('USD', 'Currency: USD'),
  },
  lines: [INVOICE_LINE('Glycerin USP', '2000', '1.15'), INVOICE_LINE('SLES 70', '1000', '0.98')],
  charges: [
    INVOICE_CHARGE('freight', '450.00', 'Freight                      USD 450.00'),
    INVOICE_CHARGE('insurance', '60.00', 'Insurance                    USD 60.00'),
  ],
};

function chips(body, results) {
  const question = typed(body);
  const match = /S08-CHIPS\s+([0-9a-f-]{36})/.exec(question);
  if (match === null) {
    return null;
  }
  if (results.length === 0) {
    return toolUse('toolu_s08_calc', 'calculate_formula', { formulaVersionId: match[1] });
  }

  return text('حسبتها بالمحرك، الأرقام قدامك في الشرائح تحت.');
}

function answer(body) {
  if (body.tool_choice?.name === 'report_shipping_document') {
    return toolUse('toolu_ship_doc', 'report_shipping_document', SHIPPING_INVOICE);
  }
  const last = body.messages?.at(-1);
  const results = Array.isArray(last?.content) ? last.content.filter((block) => block.type === 'tool_result') : [];
  const scripted = chips(body, results) ?? formulation(body, results);
  if (scripted !== null) {
    return scripted;
  }
  if (results.length > 0) {
    return text(results.some((result) => result.is_error) ? 'محتاج موافقتك الأول: اسمح بالفئة المطلوبة من لوحة المساعد.' : 'الأداة اتنفذت من غير ما أخترع أي رقم.');
  }
  if (!Array.isArray(body.tools) || !body.tools.some((tool) => tool.name === 'calculate_formula')) {
    return text('تمام.');
  }

  return { content: [{ type: 'tool_use', id: 'toolu_stub', name: 'calculate_formula', input: { formulaVersionId: '00000000-0000-4000-8000-000000000000' } }], stop_reason: 'tool_use' };
}

createServer((request, response) => {
  const send = (status, payload) => { response.writeHead(status, { 'content-type': 'application/json' }); response.end(JSON.stringify(payload)); };

  if (request.url === '/__requests') {
    if (request.method === 'DELETE') { requests.length = 0; }
    return send(200, requests);
  }
  if (request.url === '/up') {
    return send(200, { ok: true });
  }

  let raw = '';
  request.on('data', (chunk) => { raw += chunk; });
  request.on('end', () => {
    if (request.method !== 'POST' || request.url !== '/v1/messages') {
      return send(404, { error: { type: 'not_found_error' } });
    }
    const body = JSON.parse(raw);
    requests.push(body);
    send(200, { id: 'msg_stub', type: 'message', role: 'assistant', model: body.model, ...answer(body), usage });
  });
}).listen(port, '127.0.0.1');
