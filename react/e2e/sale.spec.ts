import { expect, test } from '@playwright/test'
import { SKU, openSale, payable, rows, scan } from './helpers'

test.describe('tìm và thêm sản phẩm', () => {
  test('tìm không dấu, ↓ Enter chọn dòng 2', async ({ page }) => {
    await openSale(page)
    const search = page.getByRole('combobox', { name: 'Tìm sản phẩm' })
    await search.fill('biomil plus')
    await expect(page.getByRole('listbox').getByRole('option').first()).toContainText('Biomil Plus')
    await search.press('ArrowDown')
    await search.press('Enter')
    await expect(rows(page)).toHaveCount(1)
  })

  test('quét barcode thật và SKU; quét hai lần cùng mã thì cộng dồn', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomilBarcode)
    await scan(page, SKU.biomil400)
    await expect(rows(page)).toHaveCount(1)
    await expect(page.getByLabel(`Số lượng ${SKU.biomil400}`)).toHaveValue('2')
    await expect(payable(page)).toContainText('650.000')
  })

  test('mã không có: báo lỗi, bôi đen để lần quét sau ghi đè', async ({ page }) => {
    await openSale(page)
    await scan(page, '999999999')
    await expect(page.getByText('Không tìm thấy mã 999999999')).toBeVisible()
    const selected = await page.getByRole('combobox', { name: 'Tìm sản phẩm' }).evaluate((el: HTMLInputElement) => el.selectionEnd! - el.selectionStart!)
    expect(selected).toBe(9)
  })

  test('F2 về ô tìm hàng, F4 về ô tìm khách', async ({ page }) => {
    await openSale(page)
    await page.locator('aside').click()
    await page.keyboard.press('F2')
    await expect(page.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeFocused()
    await page.keyboard.press('F4')
    await expect(page.getByRole('combobox', { name: 'Tìm khách' })).toBeFocused()
  })
})
