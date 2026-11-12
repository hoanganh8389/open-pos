import { expect, test, type Page, type Response } from '@playwright/test'
import fs from 'node:fs'
import { SKU, payCash, scan, waitShift } from '../e2e/helpers'

// Máy bán thật trong vỏ WP → module pos của kế toán (hybrid: đơn, hoàn, tra đơn, khách đi API thật; danh mục / tồn /
// khuyến mãi vẫn giả nhưng cùng dữ liệu đã nạp hai bên). Mỗi lần chạy tạo đơn và phiếu hoàn THẬT trong sổ thử.

const COOKIES = process.env.E2E_WP_COOKIES ?? ''
test.skip(!COOKIES || !fs.existsSync(COOKIES), 'Thiếu E2E_WP_COOKIES (cookie đăng nhập WP) — bỏ qua e2e thật')

const isModule = (r: Response, method: string, path: RegExp) => r.request().method() === method && /\/api\/v1\/m\/pos\//.test(r.url()) && path.test(r.url())

test.beforeEach(async ({ context }) => {
  const cookies = JSON.parse(fs.readFileSync(COOKIES, 'utf8')) as { name: string; value: string; domain: string; path: string }[]
  await context.addCookies(cookies.map((c) => ({ ...c, httpOnly: true })))
})

async function openRealSale(page: Page) {
  const boot = page.waitForResponse((r) => isModule(r, 'GET', /\/bootstrap/))
  await page.goto('sale')
  expect((await boot).status()).toBe(200)
  await expect(page.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeEnabled({ timeout: 30_000 })
  await waitShift(page)
  // Module cấp số phiếu lúc lưu đơn, không cấp trước.
  await expect(page.getByText('Số phiếu: cấp khi lưu')).toBeVisible()
  await expect(page.getByText('Phiên đăng nhập đã hết')).toHaveCount(0)
}

test.describe.serial('bán thật qua kế toán', () => {
  let code = ''

  test('bán một hộp tiền mặt → kế toán nhận đơn, trả mã phiếu HD…', async ({ page }) => {
    const errors: string[] = []
    page.on('pageerror', (e) => errors.push(e.message))
    await openRealSale(page)

    await scan(page, SKU.biomil400)
    await expect(page.getByTestId('pay-total')).toHaveText('325.000')
    const saved = page.waitForResponse((r) => isModule(r, 'POST', /\/orders$/))
    const result = await payCash(page)
    const res = await saved
    expect(res.status(), await res.text()).toBe(201)
    const order = (await res.json()).data.order as { code: string; total: number; status: string }
    expect(order).toMatchObject({ total: 325_000, status: 'completed' })
    expect(order.code).toMatch(/^HD\d{10}$/)
    await expect(result).toBeVisible()
    await expect(result).toContainText(order.code)
    code = order.code
    expect(errors).toEqual([])
  })

  test('hoàn đơn vừa bán bằng tiền mặt → kế toán lập phiếu hoàn TH…', async ({ page }) => {
    test.skip(!code, 'bài bán không chạy được')
    await openRealSale(page)
    await page.getByRole('navigation').getByRole('link', { name: 'Hoàn hàng' }).click()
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
    expect(ret.code).toMatch(/^TH\d{10}$/)
    expect(ret.refundTotal).toBe(325_000)
  })
})
