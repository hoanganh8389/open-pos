const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');

function setup(orders) {
  const calls = [], jobs = [], marked = [], messages = [];
  const popup = { closed: false, close() { this.closed = true; } };
  const sandbox = {
    window: { posTailwindConfig: { autoPrintBill: 1 } }, FormData, console,
    document: { getElementById: () => ({ outerHTML: '<div id="receipt-content">screen</div>' }) },
    fetch: async (_url, { body }) => {
      const id = Number(body.get('order_id'));
      calls.push(id);
      return { ok: true, json: async () => orders[id]
        ? { success: true, data: orders[id] } : { success: false } };
    },
  };
  vm.createContext(sandbox);
  for (const file of ['pos-payment.js', 'pos-order.js', 'pos-viettel-tax.js']) {
    vm.runInContext(fs.readFileSync(path.join(__dirname, '../assets/js', file), 'utf8'), sandbox);
  }
  sandbox.window.TGSReceiptTemplate = {
    openPrintWindow: () => popup,
    generate: order => `<div id="receipt-content">${order.code}</div>`,
    getPrintStyles: () => '#receipt-content { width:72mm; }',
    printHtmlContent: async html => { jobs.push(html); return true; },
  };
  const ctx = {
    ...sandbox.window.posPaymentMethods, ...sandbox.window.posOrderMethods,
    lastOrderInfo: { order_id: 10, sale_code: 'MAIN' },
    showToast: (...args) => messages.push(args),
    markPrintedByOrderId: async id => { marked.push(id); return true; },
    markPrinted: () => marked.push(10),
  };
  return { ctx, calls, jobs, marked, messages, popup, sandbox };
}

test('manual print reads saved child link and prints both in one ordered job', async () => {
  const s = setup({ 10: { code: 'MAIN', promo_split: { order_id: 11 } }, 11: { code: 'MAINZ' } });
  await s.ctx.printReceipt();
  assert.deepEqual(s.calls, [10, 11]);
  assert.equal(s.jobs.length, 1);
  assert.ok(s.jobs[0].indexOf('>MAIN<') < s.jobs[0].indexOf('>MAINZ<'));
  assert.match(s.jobs[0], /break-before: page/);
  assert.equal((s.jobs[0].match(/class="receipt-batch-content"/g) || []).length, 2);
  assert.doesNotMatch(s.jobs[0], /id="receipt-content"/);
  assert.deepEqual(s.marked, [11, 10]);
});

test('auto print uses same batch and does not print the child twice', async () => {
  const s = setup({ 10: { code: 'MAIN', promo_split: { order_id: 11 } }, 11: { code: 'MAINZ' } });
  await s.ctx.printAllBillsAfterTax();
  assert.equal(s.jobs.length, 1);
  assert.deepEqual(s.calls, [10, 11]);
});

test('missing child blocks printing and marking either bill', async () => {
  const s = setup({ 10: { code: 'MAIN', promo_split: { order_id: 11 } } });
  assert.equal(await s.ctx.printReceipt(), false);
  assert.equal(s.jobs.length, 0);
  assert.equal(s.marked.length, 0);
  assert.equal(s.popup.closed, true);
  assert.equal(s.ctx.isReceiptLoading, false);
  assert.equal(s.messages[0][0], 'error');
});

test('single bill preserves existing receipt and ignores stale client child state', async () => {
  const s = setup({ 10: { code: 'MAIN' } });
  s.ctx.viettelItemReview = { promoSplit: { order_id: 99 } };
  await s.ctx.printReceipt();
  assert.deepEqual(s.calls, [10]);
  assert.deepEqual(s.jobs, ['<div id="receipt-content">screen</div>']);
  assert.deepEqual(s.marked, [10]);
});

test('repeated click while busy does not start another print', async () => {
  const s = setup({});
  s.ctx.isReceiptLoading = true;
  assert.equal(await s.ctx.printReceipt(), false);
  assert.equal(s.calls.length, 0);
});

test('both review screens disable transfer and exclusion without network writes', () => {
  const s = setup({});
  const retry = s.sandbox.initViettelTaxPage();
  for (const ctx of [s.ctx, retry]) {
    ctx.showToast = () => {};
    const item = { item_id: 1, excluded: false, lockedOff: false, lockedOn: false };
    assert.equal(ctx.canToggleReviewTaxLine(item), false);
    ctx.askMoveReviewLine(item, 'to_promo');
    ctx.confirmMoveReviewLine();
    ctx.toggleReviewTaxLine(item);
    assert.equal(item.excluded, false);
  }
  assert.equal(s.calls.length, 0);
});
