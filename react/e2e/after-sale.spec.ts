import { expect, test, type Page } from '@playwright/test'
import { SKU, openSale, payCash, scan, setScenarios } from './helpers'

// C5 hoá đơn điện tử, #22 đổi hàng, D4 chế độ dự phòng — trên fake API (WP + plugin Viettel giả).

async function sellOne(page: Page, sku: string): Promise<string> {
  await scan(page, sku)
  const result = await payCash(page)
  await expect(result).toBeVisible()
  const title = (await result.getByRole('heading').first().textContent()) ?? ''
  return title.replace(/.*Đã chốt đơn\s*/, '').trim()
}

test.describe('sau bán', () => {
  test('hoá đơn VAT: từ màn kết quả, nhập MST công ty (luật như POS cũ), gửi thuế — phát hành ngầm', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.kun)
    const result = await payCash(page)
    await result.getByRole('button', { name: 'Hoá đơn VAT' }).click()
    const dialog = page.getByRole('dialog').filter({ hasText: 'Khách xuất hoá đơn' })
    await expect(dialog.getByText('Dòng gửi thuế (1/1)')).toBeVisible()
    await dialog.getByRole('textbox', { name: 'Mã số thuế / CCCD' }).fill('12345')
    await dialog.getByRole('button', { name: 'Gửi thuế', exact: true }).click()
    await expect(dialog.getByText(/Mã số thuế phải có 10 số, 12 số/)).toBeVisible()
    await dialog.getByRole('textbox', { name: 'Mã số thuế / CCCD' }).fill('0101234567')
    await dialog.getByRole('button', { name: /Tra cứu/ }).click()
    await expect(dialog.getByRole('textbox', { name: 'Tên công ty' })).toHaveValue('CÔNG TY TNHH THỬ NGHIỆM')
    await dialog.getByRole('textbox', { name: 'Tên khách hàng (người mua)' }).fill('Nguyễn An')
    await dialog.getByRole('button', { name: 'Gửi thuế', exact: true }).click()
    await expect(page.getByText(/đã phát hành hoá đơn & gửi CQT thành công \(số 1001\)/)).toBeVisible()
  })

  test('đổi hàng: tra đơn ở màn hoàn, đổi sang món đắt hơn, chỉ trả phần chênh', async ({ page }) => {
    await openSale(page)
    const code = await sellOne(page, SKU.kun) // 14.000đ
    await page.keyboard.press('Enter')
    await page.getByRole('navigation').getByRole('link', { name: 'Hoàn hàng' }).click()
    await page.getByRole('textbox', { name: 'Mã đơn cần hoàn' }).fill(code)
    await page.getByRole('button', { name: 'Hoàn / đổi' }).click()
    const ret = page.getByRole('dialog').filter({ hasText: `Hoàn hàng đơn ${code}` })
    await ret.getByRole('textbox', { name: `Hoàn ${SKU.kun}` }).fill('1')
    await ret.getByRole('textbox', { name: `Hoàn ${SKU.kun}` }).press('Enter')
    await ret.getByRole('textbox', { name: 'Lý do hoàn' }).fill('Đổi vị')
    await ret.getByRole('button', { name: 'Đổi hàng' }).click()

    const banner = page.getByTestId('exchange-banner')
    await expect(banner).toContainText(`Đang đổi hàng cho phiếu ${code}`)
    await expect(banner).toContainText('trừ 14.000')
    await scan(page, SKU.biomil400) // 325.000đ
    await expect(page.getByTestId('pay-total')).toHaveText('311.000 đ')
    const result = await payCash(page)
    await expect(result).toBeVisible()
    await expect(page.getByText(/Đổi hàng: phiếu hoàn .*, trừ 14\.000đ/)).toBeVisible()
  })

  test('API kế toán chết: bán dự phòng, đơn chờ gửi; sống lại thì gửi lên', async ({ page }) => {
    await openSale(page)
    await setScenarios(page, ['pg_down'])
    await scan(page, SKU.kun)
    await page.keyboard.press('F7')
    const cash = page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })
    await cash.getByRole('button', { name: 'Xác nhận (Enter)' }).click()
    await page.getByRole('button', { name: 'Bán dự phòng' }).click({ timeout: 20_000 })
    const result = page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })
    await expect(result).toContainText('Chế độ dự phòng')
    await expect(page.getByTestId('fallback-banner')).toContainText('1 đơn chờ gửi kế toán')
    await result.getByRole('button', { name: /Bán đơn mới/ }).click()

    await setScenarios(page, [])
    await page.getByTestId('fallback-banner').getByRole('button', { name: 'Gửi lại ngay' }).click()
    await expect(page.getByText('Đã gửi 1 đơn dự phòng lên kế toán.')).toBeVisible()
    await expect(page.getByTestId('fallback-banner')).toBeHidden()
  })
})
