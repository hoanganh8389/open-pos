import { expect, test, type Page, type Response } from '@playwright/test'
import fs from 'node:fs'
import { SKU, payCash, scan, waitShift } from '../e2e/helpers'

// Máy bán thật trong vỏ WP → module pos của kế toán (hybrid: đơn, hoàn, tra đơn, khách, danh mục, tồn, khuyến mãi đi API thật;
// còn giả: tạo khách mới, tích điểm, chuyển bill Z — dải vàng nói rõ khi dùng tới). Mỗi lần chạy tạo đơn và phiếu hoàn THẬT trong sổ thử.

const COOKIES = process.env.E2E_WP_COOKIES ?? ''
test.skip(!COOKIES || !fs.existsSync(COOKIES), 'Thiếu E2E_WP_COOKIES (cookie đăng nhập WP) — bỏ qua e2e thật')

const isModule = (r: Response, method: string, path: RegExp) => r.request().method() === method && /\/api\/v1\/m\/pos\//.test(r.url()) && path.test(r.url())

test.beforeEach(async ({ context }) => {
  const cookies = JSON.parse(fs.readFileSync(COOKIES, 'utf8')) as { name: string; value: string; domain: string; path: string }[]
  await context.addCookies(cookies.map((c) => ({ ...c, httpOnly: true })))
})

async function openRealSale(page: Page) {
  const boot = page.waitForResponse((r) => isModule(r, 'GET', /\/bootstrap/))
  const catalog = page.waitForResponse((r) => isModule(r, 'GET', /\/catalog\/snapshot/))
  await page.goto('./')
  expect((await boot).status()).toBe(200)
  // Danh mục + giá lấy từ kế toán (bảng giá của chi nhánh, NT-BH-006), không từ dữ liệu giả.
  expect((await catalog).status()).toBe(200)
  await expect(page.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)
  // Module cấp số phiếu lúc lưu đơn, không cấp trước.
  await expect(page.getByTestId('invoice-code')).toHaveValue('Cấp khi lưu')
  await expect(page.getByText('Phiên đăng nhập đã hết')).toHaveCount(0)
  // Bản hybrid: dải vàng chỉ hiện khi thật sự dùng phần còn giả; bán bình thường không có dải "chưa nối API".
  await expect(page.getByText(/chưa nối API/)).toHaveCount(0)
}

/**
 * NT-BH-034: shop có plugin Viettel tự mở màn "Khách xuất hoá đơn" sau thanh toán — bài này không xét hoá đơn.
 * [2026-12-05 08:40 AM Võ Hoàng] Chốt 01/12: không còn "Hủy gửi thuế (Esc)" — để trống người mua, bấm "Gửi thuế & in bill" (Khách lẻ) (đóng góp)
 */
async function skipEinvoice(page: Page) {
  const einvoice = page.getByRole('dialog').filter({ hasText: 'Khách xuất hoá đơn' })
  const result = page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })
  await expect(einvoice.or(result).first()).toBeVisible({ timeout: 20_000 })
  if (await einvoice.isVisible()) {
    await expect(einvoice.getByText(/^Dòng gửi thuế \(\d+\/\d+\)$/)).toBeVisible({ timeout: 20_000 })
    await einvoice.getByRole('button', { name: 'Gửi thuế & in bill (Enter)' }).click()
    await expect(einvoice).toBeHidden()
  }
}

test.describe.serial('bán thật qua kế toán', () => {
  let code = ''

  test('bán một hộp tiền mặt → kế toán nhận đơn, trả mã phiếu HD…', async ({ page }) => {
    const errors: string[] = []
    page.on('pageerror', (e) => errors.push(e.message))
    await openRealSale(page)

    await scan(page, SKU.biomil400)
    await expect(page.getByTestId('pay-total')).toHaveText('325.000 đ')
    const saved = page.waitForResponse((r) => isModule(r, 'POST', /\/orders$/))
    const result = await payCash(page)
    await skipEinvoice(page)
    const res = await saved
    expect(res.status(), await res.text()).toBe(201)
    const order = (await res.json()).data.order as { code: string; total: number; status: string }
    expect(order).toMatchObject({ total: 325_000, status: 'completed' })
    // [19/11/2026 Võ Hoàng] NT-BH-027: mã bill mặc định dạng shop ({shop}BT{5 số}); chi nhánh mã lạ giữ HD…
    expect(order.code).toMatch(/^(HD\d{10}|[A-Z0-9]{1,5}B[T-Z]\d{5})$/)
    await expect(result).toBeVisible()
    await expect(result).toContainText(order.code)
    code = order.code
    expect(errors).toEqual([])
  })

  test('hoàn đơn vừa bán bằng tiền mặt → kế toán lập phiếu hoàn TH…', async ({ page }) => {
    test.skip(!code, 'bài bán không chạy được')
    await openRealSale(page)
    // Menu kiểu màn cũ (nhóm "Tổng quan" → "Hoàn hàng"): mở thành TAB trên màn bán (H1, 16/11), màn Hoàn hàng React trong tab.
    await page.locator('.pos-compact-menu__group-toggle', { hasText: 'Tổng quan' }).click()
    await page.locator('[data-compact-page-trigger]', { hasText: 'Hoàn hàng' }).first().click()
    await expect(page.locator('.pos-page-tab.is-active', { hasText: 'Hoàn hàng' })).toBeVisible({ timeout: 30_000 })
    await page.getByRole('textbox', { name: 'Mã đơn cần hoàn' }).fill(code)
    const lookup = page.waitForResponse((r) => isModule(r, 'GET', /\/orders\/lookup/))
    await page.getByRole('button', { name: 'Hoàn / đổi' }).click()
    expect((await lookup).status()).toBe(200)

    const dlg = page.getByRole('dialog').filter({ hasText: `Hoàn hàng đơn ${code}` })
    await expect(dlg).toBeVisible()
    await dlg.getByRole('textbox', { name: `Hoàn ${SKU.biomil400}` }).fill('1')
    await dlg.getByRole('textbox', { name: 'Lý do hoàn' }).fill('E2E thật — khách đổi ý')
    const saved = page.waitForResponse((r) => isModule(r, 'POST', /\/returns$/))
    await dlg.getByRole('button', { name: /Xác nhận hoàn/ }).click()
    const res = await saved
    expect(res.status(), await res.text()).toBe(201)
    const ret = (await res.json()).data as { code: string; refundTotal: number }
    expect(ret.code).toMatch(/^(TH\d{10}|[A-Z0-9]{1,5}\.B\d{5,})$/)
    expect(ret.refundTotal).toBe(325_000)
  })

  test('ca bán thật: mở ca 1.000.000 → bán 1 hộp tiền mặt → két phải có 1.014.000 → chốt ca (NT-BH-007)', async ({ page }) => {
    await openRealSale(page)
    // Thẻ nhân viên kiểu màn cũ → "Chốt ca cuối ngày" mở màn Chốt ca của máy bán.
    await page.locator('.pos-compact-menu__group-toggle:has(.pos-compact-account__avatar)').click()
    await page.locator('.pos-shift-close').click()
    const cash = page.getByRole('textbox', { name: 'Tiền đầu ca' })
    const closeBtn = page.getByRole('button', { name: /^(Vẫn chốt ca|Chốt ca)$/ })
    await expect(cash.or(closeBtn)).toBeVisible({ timeout: 20_000 })
    // Lần chạy trước để lại ca mở: chốt ca đó trước (ghi lý do nếu còn việc dở).
    if (await closeBtn.isVisible()) {
      const old = page.getByRole('textbox', { name: 'Tiền mặt đếm được' })
      await old.fill('0')
      await old.press('Enter')
      await page.getByRole('textbox', { name: 'Ghi chú chốt ca' }).fill('E2E dọn ca cũ')
      await closeBtn.click()
      await page.getByRole('button', { name: 'Mở ca mới' }).click()
    }
    await cash.fill('1000000')
    await cash.press('Enter')
    const opened = page.waitForResponse((r) => isModule(r, 'POST', /\/shifts\/open$/))
    await page.getByRole('button', { name: 'Mở ca' }).click()
    expect((await opened).status()).toBe(201)
    await expect(page.getByText('Két phải có').locator('..')).toContainText('1.000.000')

    // Chốt ca mở thành tab (H1): về tab Bán hàng (giỏ hàng vẫn ở đó).
    await page.locator('.pos-page-tab', { hasText: 'Bán hàng' }).first().click()
    await scan(page, SKU.kun)
    const done = await payCash(page)
    await skipEinvoice(page)
    await expect(done).toContainText('Đã chốt đơn')
    await done.getByRole('button', { name: /Bán đơn mới/ }).click()

    await page.locator('.pos-compact-menu__group-toggle:has(.pos-compact-account__avatar)').click()
    await page.locator('.pos-shift-close').click()
    await expect(page.getByText('Két phải có').locator('..')).toContainText('1.014.000')
    const counted = page.getByRole('textbox', { name: 'Tiền mặt đếm được' })
    await counted.fill('1014000')
    await counted.press('Enter')
    const closed = page.waitForResponse((r) => isModule(r, 'POST', /\/shifts\/close$/))
    await page.getByRole('button', { name: 'Chốt ca', exact: true }).click()
    expect((await closed).status()).toBe(200)
    await expect(page.getByRole('status').filter({ hasText: 'Đã chốt ca' })).toBeVisible()
  })
})
