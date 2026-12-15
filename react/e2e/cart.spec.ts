import { expect, test } from '@playwright/test'
import { SKU, openSale, payable, rows, scan } from './helpers'

test.describe('giỏ hàng nhiều tab', () => {
  // NT-BH-022 (17/11/2026): thu ngân không giảm tay — dòng hàng không còn ô nhập giảm.
  test('sửa SL, không có ô giảm tay, tổng gồm thuế đúng', async ({ page }) => {
    await openSale(page, '?scenario=no_manual_promo')
    await scan(page, SKU.biomil400)
    await scan(page, SKU.kun)
    const qty = page.getByLabel(`Số lượng ${SKU.biomil400}`)
    await qty.fill('3')
    await qty.press('Enter')
    await expect(page.getByLabel(`Chiết khấu % ${SKU.kun}`)).toHaveCount(0)
    // 3 × 325.000 + 14.000
    await expect(payable(page)).toContainText('989.000')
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
