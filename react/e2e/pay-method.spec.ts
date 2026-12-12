import { expect, test } from '@playwright/test'
import { SKU, openSale, scan } from './helpers'

// [2026-12-11 Võ Hoàng] Ô "Hình thức TT" không mặc định Tiền mặt: phải chọn rồi mới thanh toán (đóng góp)
test.describe('hình thức thanh toán bắt buộc chọn', () => {
  test('bấm Thanh toán khi chưa chọn: không mở thanh toán, ô đỏ + nhắc + con trỏ vào ô; chọn Tiền mặt thì hết đỏ, thanh toán được', async ({ page }) => {
    await openSale(page)
    const method = page.getByLabel('Hình thức TT')
    await expect(method).toHaveValue('')
    await scan(page, SKU.kun)
    await page.getByRole('button', { name: 'Thanh toán', exact: true }).click()
    await expect(page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })).toBeHidden()
    await expect(method).toHaveClass(/is-pay-missing/)
    await expect(method).toBeFocused()
    await expect(page.getByRole('alert').filter({ hasText: 'Chọn hình thức thanh toán' })).toBeVisible()
    await method.selectOption({ label: 'Tiền mặt (F7)' })
    await expect(method).not.toHaveClass(/is-pay-missing/)
    await page.getByRole('button', { name: 'Thanh toán', exact: true }).click()
    const cash = page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })
    const promoTable = page.getByRole('dialog', { name: 'Chọn quà tặng / giá khuyến mãi' })
    await expect(cash.or(promoTable)).toBeVisible()
  })

  test('F7 = chọn thẳng Tiền mặt (ô đổi theo); hoá đơn mới (+) lại trống', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.kun)
    await page.keyboard.press('F7')
    const method = page.getByLabel('Hình thức TT')
    await expect(method).not.toHaveValue('')
    await expect(method.locator('option:checked')).toHaveText('Tiền mặt (F7)')
    await page.keyboard.press('Escape')
    await page.getByRole('button', { name: 'Thêm hoá đơn' }).click()
    await expect(method).toHaveValue('')
  })
})
