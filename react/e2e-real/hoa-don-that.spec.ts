import { expect, test, type Page, type Response } from '@playwright/test'
import fs from 'node:fs'
import { SKU, payCash, scan, waitShift } from '../e2e/helpers'

// NT-BH-034 trên hệ thống thật: máy bán trong vỏ WP shop2 → module pos kế toán (Docker) + plugin hoá đơn Viettel ở website.
// AN TOÀN: mặc định KHÔNG bấm "Gửi thuế" (dừng sau bước kiểm luật người mua). Chỉ đặt E2E_EINVOICE_ISSUE=1 khi đã kiểm plugin
// Viettel của shop CHƯA khai tài khoản (website trả "Chưa cấu hình Viettel Invoice", không gọi ra Viettel) hoặc là tài khoản
// môi trường thử — KHÔNG BAO GIỜ với tài khoản thật. Viettel từ chối người mua (kịch bản 7) giả ở trình duyệt (__fakeSend).
// Chạy: E2E_WP_COOKIES=<cookie.json> E2E_EINVOICE_ISSUE=1 npx playwright test -c playwright.real.config.ts e2e-real/hoa-don-that.spec.ts

const COOKIES = process.env.E2E_WP_COOKIES ?? ''
const ISSUE = process.env.E2E_EINVOICE_ISSUE === '1'
const LOG = process.env.E2E_HD_LOG ?? ''
test.skip(!COOKIES || !fs.existsSync(COOKIES), 'Thiếu E2E_WP_COOKIES (cookie đăng nhập WP) — bỏ qua e2e thật')

// MST doanh nghiệp công khai (Vinamilk) để tra cứu; CCCD giả 12 số.
const MST_CONG_KHAI = '0300588569'
const CCCD_GIA = '079000000001'

type Ajax = { t: number; action: string; status: number; body: string; done: number; fake?: boolean }
const isModule = (r: Response, method: string, path: RegExp) => r.request().method() === method && /\/api\/v1\/m\/pos\//.test(r.url()) && path.test(r.url())

// Máy bán chạy kèm service worker (phần còn giả của bản hybrid) nên Playwright không thấy thân POST: ghi AJAX website bằng
// cách bọc fetch trong trang (initScript bên dưới) rồi đọc lại.
const ajaxLog = (page: Page) => page.evaluate(() => (window as unknown as { __ajax: Ajax[] }).__ajax ?? [])
const prints = (page: Page) => page.evaluate(() => (window as unknown as { __prints: number[] }).__prints ?? [])

/** Chờ AJAX website `action` (lần thứ `nth`, đếm từ 1) trả lời xong. */
async function waitAjax(page: Page, action: string, nth = 1, timeout = 60_000): Promise<Ajax> {
  let hit: Ajax | undefined
  await expect
    .poll(async () => {
      hit = (await ajaxLog(page)).filter((a) => a.action === action)[nth - 1]
      return hit?.done ?? 0
    }, { timeout, message: `chờ AJAX ${action}` })
    .toBeGreaterThan(0)
    .catch(async (e: unknown) => {
      console.log('AJAX đã ghi:', JSON.stringify(await ajaxLog(page)).slice(0, 2000), await page.evaluate(() => String(window.fetch).slice(0, 120)))
      throw e
    })
  return hit!
}

function dump(name: string, data: unknown) {
  if (!LOG) return
  const all = fs.existsSync(LOG) ? (JSON.parse(fs.readFileSync(LOG, 'utf8')) as Record<string, unknown>) : {}
  all[name] = data
  fs.writeFileSync(LOG, JSON.stringify(all, null, 1))
}

test.beforeEach(async ({ context }) => {
  const cookies = JSON.parse(fs.readFileSync(COOKIES, 'utf8')) as { name: string; value: string; domain: string; path: string }[]
  await context.addCookies(cookies.map((c) => ({ ...c, httpOnly: true })))
  // Đếm lần in bill (printReceipt gắn một iframe ẩn rồi gọi print()) + ghi AJAX website; __fakeSend = giả câu trả lời phát hành.
  await context.addInitScript(() => {
    const w = window as unknown as { __prints: number[]; __ajax: Ajax[]; __fakeSend?: unknown }
    w.__prints = []
    w.__ajax = []
    const orig = window.fetch.bind(window)
    window.fetch = async (input: RequestInfo | URL, init?: RequestInit) => {
      // Lớp chặn fetch của phần giả (MSW) gói lời gọi thành Request trước khi tới đây: đọc thân từ Request.
      let action = init?.body instanceof URLSearchParams ? init.body.get('action') ?? '' : ''
      if (!action && input instanceof Request && input.method === 'POST' && /admin-ajax/.test(input.url)) {
        action = new URLSearchParams(await input.clone().text()).get('action') ?? ''
      }
      // [2026-11-25 Võ Hoàng] Máy bán gọi plugin Viettel qua REST tgs-pos/v1/einvoice/{id}/… (chạy đúng handler AJAX cũ): ghi theo tên
      // action AJAX tương ứng để các bước chờ / __fakeSend bên dưới giữ nguyên.
      if (!action) {
        const u = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url
        const m = /\/tgs-pos\/v1\/einvoice\/\d+\/(review|issue|retry|email)(?:[?#]|$)/.exec(u)
        const REST_ACTION: Record<string, string> = {
          review: 'tgs_viettel_pos_get_items_for_review', issue: 'tgs_viettel_send_from_sale', retry: 'tgs_viettel_pos_retry_invoice', email: 'tgs_viettel_pos_send_invoice_email',
        }
        if (m) action = REST_ACTION[m[1]!] ?? ''
      }
      if (!action) return orig(input, init)
      const e: Ajax = { t: Date.now(), action, status: 0, body: '', done: 0 }
      w.__ajax.push(e)
      if (action === 'tgs_viettel_send_from_sale' && w.__fakeSend) {
        // __fakeSend viết theo khuôn AJAX { success, data }; lời gọi REST thì đổi sang khuôn REST WP (lỗi → 422 + data.details).
        const fake = w.__fakeSend as { success?: boolean; data?: { message?: string } }
        const rest = /\/tgs-pos\/v1\//.test(typeof input === 'string' ? input : input instanceof URL ? input.href : input.url)
        const status = rest && !fake.success ? 422 : 200
        const body = !rest ? fake : fake.success ? fake.data ?? {} : { code: 'einvoice_failed', message: fake.data?.message ?? '', data: { status, details: fake.data ?? {} } }
        Object.assign(e, { status, body: JSON.stringify(body), done: Date.now(), fake: true })
        return new Response(e.body, { status, headers: { 'content-type': 'application/json' } })
      }
      try {
        const res = await orig(input, init)
        void res.clone().text().then((t) => Object.assign(e, { status: res.status, body: t.slice(0, 500), done: Date.now() }))
        return res
      } catch (err) {
        Object.assign(e, { status: -1, body: String(err), done: Date.now() })
        throw err
      }
    }
    new MutationObserver((ms) => {
      for (const m of ms) for (const n of m.addedNodes) if (n instanceof HTMLIFrameElement && n.getAttribute('aria-hidden') === 'true') w.__prints.push(Date.now())
    }).observe(document, { childList: true, subtree: true })
  })
})

async function openRealSale(page: Page) {
  await page.goto('./')
  await expect(page.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)
  const einvoice = await page.evaluate(() => (window as unknown as { __POS_BOOT__?: { einvoice?: boolean } }).__POS_BOOT__?.einvoice)
  expect(einvoice, 'trang vỏ shop2 phải báo einvoice = true (có plugin Viettel)').toBe(true)
}

/** Bán 1 sản phẩm tiền mặt; trả mã + id đơn của kế toán. Màn "Khách xuất hoá đơn" tự mở. */
async function sellAndAutoOpen(page: Page, sku: string) {
  await scan(page, sku)
  const saved = page.waitForResponse((r) => isModule(r, 'POST', /\/orders$/))
  await payCash(page)
  const res = await saved
  expect(res.status(), await res.text()).toBe(201)
  const order = (await res.json()).data.order as { id: string; code: string }
  const dialog = page.getByRole('dialog').filter({ hasText: 'Khách xuất hoá đơn' })
  await expect(dialog).toBeVisible({ timeout: 15_000 })
  await expect(dialog).toContainText(order.code)
  // Bản sao phiếu bán ở website + dữ liệu review (hỏi lại 2 giây / lần khi bản sao chưa ghi xong).
  await expect(dialog.getByText(/^Dòng gửi thuế \(\d+\/\d+\)$/)).toBeVisible({ timeout: 20_000 })
  return { order, dialog }
}

test.describe.serial('hoá đơn điện tử tại quầy — thật (NT-BH-034)', () => {
  let deferred: { id: string; code: string } | null = null

  test('tự mở sau thanh toán · tra MST công khai · luật người mua · Gửi thuế & in bill (phát hành ngầm)', async ({ page }) => {
    await openRealSale(page)
    const { order, dialog } = await sellAndAutoOpen(page, SKU.biomil400)
    await page.screenshot({ path: test.info().outputPath('1-tu-mo.png') })

    const mst = dialog.getByRole('textbox', { name: 'Mã số thuế / CCCD' })
    const name = dialog.getByRole('textbox', { name: 'Tên khách hàng (người mua)' })
    const company = dialog.getByRole('textbox', { name: 'Tên công ty' })
    const address = dialog.getByRole('textbox', { name: 'Địa chỉ' })
    const email = dialog.getByRole('textbox', { name: 'Email nhận hoá đơn' })
    const submit = dialog.getByRole('button', { name: 'Gửi thuế & in bill (Enter)' })

    // 2. Tra MST công khai qua website: tự điền + khoá Tên công ty, Địa chỉ.
    await mst.fill(MST_CONG_KHAI)
    await dialog.getByRole('button', { name: /Tra cứu/ }).click()
    const lk = await waitAjax(page, 'tgs_pos_lookup_tax_code', 1, 30_000)
    await expect(company).not.toHaveValue('', { timeout: 20_000 })
    await expect(company).toHaveAttribute('readonly', '')
    await expect(address).not.toHaveValue('')
    await expect(address).toHaveAttribute('readonly', '')
    dump('lookup', { lookup: lk, company: await company.inputValue(), address: await address.inputValue() })
    await page.screenshot({ path: test.info().outputPath('2-tra-mst.png') })

    // 3. Luật: có MST mà thiếu tên / tên "Khách lẻ" → báo đỏ, chưa gửi gì.
    await name.fill('')
    await submit.click()
    await expect(dialog.getByRole('alert').filter({ hasText: 'phải nhập Tên khách hàng' })).toBeVisible()
    await name.fill('Khách lẻ')
    await submit.click()
    await expect(dialog.getByRole('alert').filter({ hasText: 'không được để "Khách lẻ"' })).toBeVisible()
    await expect(name).toHaveAttribute('aria-invalid', 'true')
    await page.screenshot({ path: test.info().outputPath('3-luat-khach-le.png') })
    expect((await ajaxLog(page)).filter((a) => a.action === 'tgs_viettel_send_from_sale')).toHaveLength(0)

    await name.fill('Nguyễn Văn Thử')
    await email.fill('test@example.com')
    if (!ISSUE) {
      dump('order-A', { order, ajax: await ajaxLog(page), note: 'chưa đặt E2E_EINVOICE_ISSUE=1 — dừng trước phát hành' })
      return
    }
    // 5. Gửi thuế & in bill: bill in NGAY (trước khi website trả lời phát hành), màn đóng, phát hành chạy ngầm.
    const buyerSaved = page.waitForResponse((r) => isModule(r, 'POST', /\/invoice-buyer$/), { timeout: 60_000 })
    const clickedAt = Date.now()
    await submit.click()
    await expect(dialog).toBeHidden()
    const bs = await buyerSaved
    const iss = await waitAjax(page, 'tgs_viettel_send_from_sale')
    const z = await waitAjax(page, 'tgs_pos_sale_bill_zalo_notify')
    const pr = await prints(page)
    await expect(page.getByText(new RegExp(`Đơn ${order.code}: (đã phát hành|gửi thuế CHƯA thành công)`))).toBeVisible({ timeout: 30_000 })
    await page.screenshot({ path: test.info().outputPath('5-sau-gui.png') })
    dump('order-A', {
      order, clickedAt, prints: pr,
      invoiceBuyer: { status: bs.status(), body: (await bs.text()).slice(0, 800) },
      issue: iss, zalo: z, ajax: await ajaxLog(page),
    })
    expect(bs.status(), 'lưu người mua ở đơn kế toán').toBeLessThan(300)
    expect(pr.length, 'bill phải in').toBeGreaterThan(0)
    expect(pr[0]!, 'bill in trước khi website trả lời phát hành').toBeLessThanOrEqual(iss.done)
  })

  // [2026-12-05 08:40 AM Võ Hoàng] Chốt 01/12: không hoãn phát hành — Esc không đóng màn, không có nút "Hủy gửi thuế". Đơn chưa phát
  // hành do gián đoạn (rời màn / mất kết nối) vẫn gửi lại được ở màn Đơn hàng (bài sau) (đóng góp)
  test('Esc sau thanh toán KHÔNG hoãn: màn vẫn mở, không phát hành, không báo Zalo', async ({ page }) => {
    await openRealSale(page)
    const { order, dialog } = await sellAndAutoOpen(page, SKU.kun)
    await expect(dialog.getByRole('button', { name: /Hủy gửi thuế/ })).toHaveCount(0)
    await page.keyboard.press('Escape')
    await page.waitForTimeout(500)
    await expect(dialog).toBeVisible()
    const log = await ajaxLog(page)
    expect(log.filter((a) => a.action === 'tgs_viettel_send_from_sale' || a.action === 'tgs_pos_sale_bill_zalo_notify')).toHaveLength(0)
    dump('order-B-esc', { order, ajax: log })
    deferred = order // gián đoạn (rời màn) — đơn chưa phát hành, mở lại ở màn Đơn hàng
  })

  test('mở lại đơn chưa phát hành từ Đơn hàng · CCCD cần email · Viettel từ chối người mua → form mở lại · gửi được', async ({ page }) => {
    test.skip(!deferred, 'bài Esc không chạy được')
    await page.goto('./orders')
    const row = page.getByRole('row').filter({ hasText: deferred!.code })
    await expect(row).toBeVisible({ timeout: 30_000 })
    await row.click()
    await page.getByRole('button', { name: 'Hoá đơn điện tử' }).click()
    const dialog = page.getByRole('dialog').filter({ hasText: `Khách xuất hoá đơn — đơn ${deferred!.code}` })
    await expect(dialog.getByText(/^Dòng gửi thuế \(\d+\/\d+\)$/)).toBeVisible({ timeout: 20_000 })
    const mst = dialog.getByRole('textbox', { name: 'Mã số thuế / CCCD' })
    const submit = dialog.getByRole('button', { name: 'Gửi thuế', exact: true })

    // 3. CCCD 12 số: không tra; thiếu địa chỉ → báo; thiếu email → báo; có email → qua.
    await mst.fill(CCCD_GIA)
    await mst.blur()
    await expect(dialog.getByRole('status').filter({ hasText: 'Mã căn cước cá nhân' })).toBeVisible()
    await dialog.getByRole('textbox', { name: 'Tên khách hàng (người mua)' }).fill('Trần Thị Thử')
    await dialog.getByRole('textbox', { name: 'Địa chỉ' }).fill('')
    await submit.click()
    await expect(dialog.getByRole('alert').filter({ hasText: 'phải nhập Địa chỉ' })).toBeVisible()
    await dialog.getByRole('textbox', { name: 'Địa chỉ' }).fill('Số 1 Đường Thử, Quận 1, TP HCM')
    await dialog.getByRole('textbox', { name: 'Email nhận hoá đơn' }).fill('')
    await submit.click()
    await expect(dialog.getByRole('alert').filter({ hasText: 'phải nhập Email' })).toBeVisible()
    await page.screenshot({ path: test.info().outputPath('3-cccd-email.png') })
    await dialog.getByRole('textbox', { name: 'Email nhận hoá đơn' }).fill('test@example.com')
    if (!ISSUE) return

    // 7. Viettel từ chối người mua (giả câu trả lời ở trình duyệt, KHÔNG gọi website) → form mở lại với câu báo, sửa rồi gửi tiếp.
    await page.evaluate(() => {
      ;(window as unknown as { __fakeSend?: unknown }).__fakeSend = { success: false, data: { message: 'BUYER_TAX_CODE không hợp lệ: mã số thuế người mua sai.', step: 'issue' } }
    })
    await submit.click()
    const reopened = page.getByRole('dialog').filter({ hasText: 'Cơ quan thuế từ chối thông tin người mua' })
    await expect(reopened).toBeVisible({ timeout: 30_000 })
    await expect(reopened.getByRole('textbox', { name: 'Mã số thuế / CCCD' })).toHaveValue(CCCD_GIA)
    await page.screenshot({ path: test.info().outputPath('7-mo-lai.png') })
    await page.evaluate(() => {
      delete (window as unknown as { __fakeSend?: unknown }).__fakeSend
    })

    // Gửi lại thật (website trả lời thật).
    await reopened.getByRole('button', { name: 'Gửi thuế', exact: true }).click()
    const iss = await waitAjax(page, 'tgs_viettel_send_from_sale', 2)
    await expect(page.getByText(new RegExp(`Đơn ${deferred!.code}: (đã phát hành|gửi thuế CHƯA thành công)`)).first()).toBeVisible({ timeout: 30_000 })
    dump('order-B-reopen', { order: deferred, issue: iss, ajax: await ajaxLog(page) })
  })

  test('đơn có khách: màn điền sẵn khách của đơn (tên, SĐT); hoãn gửi thuế', async ({ page }) => {
    const phone = process.env.E2E_CUSTOMER_PHONE ?? '0909200001' // khách thử trên CN02 (Khách thử điểm)
    await openRealSale(page)
    await scan(page, SKU.kun)
    await page.keyboard.press('F4')
    const customer = page.getByRole('combobox', { name: 'Tìm khách' })
    await customer.fill(phone)
    // Dòng khách: tên + số đơn (SĐT không hiện trong dòng gợi ý).
    const found = page.getByRole('listbox').getByRole('option').filter({ hasText: /\d+ đơn/ })
    await expect(found.first()).toBeVisible({ timeout: 20_000 })
    const name = ((await found.first().textContent()) ?? '').replace(/\d+ đơn.*$/, '').trim()
    await found.first().click()
    const saved = page.waitForResponse((r) => isModule(r, 'POST', /\/orders$/))
    await payCash(page)
    const order = (await (await saved).json()).data.order as { id: string; code: string; customer: { id: string; name: string; phone: string } }
    expect(order.customer.id, 'đơn phải gắn khách đã chọn').not.toBe('')
    const dialog = page.getByRole('dialog').filter({ hasText: `Khách xuất hoá đơn — đơn ${order.code}` })
    await expect(dialog.getByText(/^Dòng gửi thuế \(\d+\/\d+\)$/)).toBeVisible({ timeout: 20_000 })
    await expect(dialog.getByRole('textbox', { name: 'Tên khách hàng (người mua)' })).toHaveValue(order.customer.name)
    if (order.customer.phone) await expect(dialog.getByRole('textbox', { name: 'Số điện thoại' })).toHaveValue(order.customer.phone)
    await page.screenshot({ path: test.info().outputPath('1-dien-san-khach.png') })
    dump('order-C-customer', { order, pickedName: name, formPhone: await dialog.getByRole('textbox', { name: 'Số điện thoại' }).inputValue() })
    await page.keyboard.press('Escape')
    await expect(dialog).toBeHidden()
  })
})
