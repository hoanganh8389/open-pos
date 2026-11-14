import { expect, test } from '@playwright/test'
import { SKU, openSale, payable, rows, scan } from './helpers'

test.describe('giỏ hàng nhiều tab', () => {
  test('sửa SL, giảm %, tổng gồm thuế đúng', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await scan(page, SKU.kun)
    const qty = page.getByLabel(`Số lượng ${SKU.biomil400}`)
    await qty.fill('3')
    await qty.press('Enter')
    const pct = page.getByLabel(`Chiết khấu % ${SKU.kun}`)
    await pct.fill('10')
    await pct.press('Enter')
    // 3 × 325.000 + (14.000 − 10%) = 975.000 + 12.600
    await expect(payable(page)).toContainText('987.600')
  })

  test('tải lại trang: còn đủ các hoá đơn, đúng tab đang mở', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.getByRole('button', { name: 'Thêm hoá đơn' }).click()
    await scan(page, SKU.kun)
    await page.waitForTimeout(500) // quá khoảng gom ghi IndexedDB (300ms)
    await openSale(page)
    await expect(page.getByRole('tab')).toHaveText([/^Hóa đơn 1 \(1\)/, /^Hóa đơn 2 \(1\)/])
    await expect(page.getByRole('tab', { selected: true })).toHaveText(/^Hóa đơn 2 \(1\)/)
    await expect(rows(page)).toContainText([SKU.kun])
  })

  test('đóng tab còn hàng phải xác nhận; xoá giỏ', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.getByRole('button', { name: 'Thêm hoá đơn' }).click()
    await scan(page, SKU.kun)
    await page.getByRole('button', { name: 'Đóng hoá đơn 1' }).click()
    await expect(page.getByRole('alertdialog')).toContainText('đang có 1 dòng hàng')
    await page.getByRole('button', { name: 'Huỷ' }).click()
    await expect(page.getByRole('tab')).toHaveCount(2)
    await page.getByRole('button', { name: 'Đóng hoá đơn 1' }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Đóng hoá đơn' }).click()
    await expect(page.getByRole('tab')).toHaveCount(1)
    await page.getByRole('button', { name: 'Xoá giỏ' }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Xoá giỏ' }).click()
    await expect(rows(page)).toHaveCount(0)
  })
})
