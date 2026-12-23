// [2026-12-23] RULE-4-F1 / NT-BH-029: nút "+ Tạo khách" ở màn bán (bản mock, MSW). Bản hybrid gọi cùng đường GET /pos/customers/check
// ở module pos kế toán (không còn MSW) — kết quả hiện cho thu ngân phải giữ đúng như dưới đây.
import { expect, test, type Page } from '@playwright/test'
import { SKU, openSale, scan } from './helpers'

const OLD = { id: 'KH-E2E-1', name: 'Chị Lan E2E', phone: '0911000111', address: '', taxCode: '', email: '', orderCount: 2, lastOrderAt: null }

async function override(page: Page, method: 'GET' | 'POST', path: string, status: number, body: unknown) {
  await page.evaluate(([m, p, s, b]) => window.__mockApi!.override(m as 'GET', p as string, s as number, b), [method, path, status, body] as const)
}

/** Gõ SĐT → "+ Tạo khách" → tên → "Dùng khách mới"; trả URL của lệnh kiểm khách. */
async function createWith(page: Page, phone: string, name: string): Promise<URL> {
  await scan(page, SKU.kun)
  await page.keyboard.press('F4')
  await page.getByRole('combobox', { name: 'Tìm khách' }).fill(phone)
  await page.getByRole('button', { name: '+ Tạo khách' }).click()
  await page.getByPlaceholder('Tên khách').fill(name)
  const req = page.waitForRequest((r) => r.url().includes('/pos/customers/check'))
  await page.getByRole('button', { name: 'Dùng khách mới' }).click()
  return new URL((await req).url())
}

test.describe('màn bán — "+ Tạo khách" (kiểm khách mới)', () => {
  test('SĐT mới: gửi SĐT + tên, chọn khách mới vào hoá đơn', async ({ page }) => {
    await openSale(page)
    const u = await createWith(page, '0911 333 444', 'Khách Mới E2E')
    expect(u.pathname).toMatch(/\/pos\/customers\/check$/)
    expect(u.searchParams.get('phone')).toBe('0911333444')
    expect(u.searchParams.get('name')).toBe('Khách Mới E2E')
    const customer = page.getByRole('combobox', { name: 'Tìm khách' })
    await expect(customer).toHaveValue('0911333444')
    await expect(customer).toHaveAttribute('title', /Khách Mới E2E/)
  })

  test('SĐT đã có: mở khách cũ và báo câu của máy chủ', async ({ page }) => {
    await openSale(page)
    // Ô tìm chưa thấy (danh mục vừa thêm ở máy khác) → hiện "+ Tạo khách"; máy chủ kiểm theo SĐT thì thấy khách cũ.
    await override(page, 'GET', '/pos/customers', 200, { ok: true, data: [] })
    const message = `SĐT ${OLD.phone} đã thuộc khách ${OLD.name} (${OLD.id}) — không tạo mới, mở khách này`
    await override(page, 'GET', '/pos/customers/check', 200, { ok: true, data: { status: 'exists', customer: OLD, message } })
    await createWith(page, OLD.phone, 'Tên gõ khác')
    await expect(page.getByRole('status').filter({ hasText: message })).toBeVisible()
    const customer = page.getByRole('combobox', { name: 'Tìm khách' })
    await expect(customer).toHaveValue(OLD.phone)
    await expect(customer).toHaveAttribute('title', OLD.name)
  })

  test('403 (không có quyền bán ở cửa hàng): không chọn khách, hiện câu báo', async ({ page }) => {
    await openSale(page)
    await override(page, 'GET', '/pos/customers/check', 403, { ok: false, error: { code: 'FORBIDDEN', message: 'Thiếu quyền pos:sell' } })
    await createWith(page, '0911555666', 'Khách Cấm')
    // FORBIDDEN: máy bán hiện câu riêng của máy chủ (core/messages/vi PREFER_SERVER).
    await expect(page.getByRole('status').filter({ hasText: 'Thiếu quyền pos:sell' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Dùng khách mới' })).toBeEnabled()
    await expect(page.getByRole('combobox', { name: 'Tìm khách' })).not.toHaveAttribute('title', /Khách Cấm/)
  })

  test('lỗi máy chủ: không chọn khách, hiện câu lỗi, bấm lại được', async ({ page }) => {
    await openSale(page)
    await override(page, 'GET', '/pos/customers/check', 500, { ok: false, error: { code: 'INTERNAL', message: 'Lỗi máy chủ thử' } })
    await createWith(page, '0911777888', 'Khách Lỗi')
    await expect(page.getByRole('status').filter({ hasText: 'Lỗi máy chủ thử' })).toBeVisible()
    await expect(page.getByRole('button', { name: 'Dùng khách mới' })).toBeEnabled()
    await expect(page.getByRole('combobox', { name: 'Tìm khách' })).not.toHaveAttribute('title', /Khách Lỗi/)
  })
})
