import { expect, test } from '@playwright/test'
import { SKU, openSale, scan } from './helpers'

// Thanh toán nhiều hình thức (F9), luật POS cũ pos-split-payment.js.

test.describe('thanh toán nhiều hình thức', () => {
  test('tiền mặt + voucher 20K + thẻ: phần chênh tự dồn, voucher đếm tờ, khớp mới cho xác nhận, bill ghi từng hình thức', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400) // 325.000
    await page.keyboard.press('F9')
    const dialog = page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })
    await expect(dialog).toBeVisible()
    const amount = (name: string) => dialog.getByRole('textbox', { name: `Số tiền ${name}` })
    const tick = (name: string) => dialog.getByRole('checkbox', { name: new RegExp(`^${name}`) })

    // Mở ra: cả tổng ở dòng cân bằng (QR, như POS cũ: QR → thẻ → tiền mặt)
    await expect(amount('QR VTB CT')).toHaveValue('325.000')
    await amount('Tiền mặt').fill('100000')
    await expect(amount('QR VTB CT')).toHaveValue('225.000')

    await tick('QR VTB CT').uncheck()
    await expect(dialog).toContainText('Còn thiếu 225.000')
    await expect(dialog.getByRole('button', { name: 'Xác nhận (Enter)' })).toBeDisabled()
    await tick('Voucher 20K').check()
    await expect(amount('Voucher 20K - TGS Dokma')).toHaveValue('220.000')
    await expect(dialog).toContainText('× 11 tờ')
    await tick('Quẹt thẻ VietinBank').check()
    await expect(amount('Quẹt thẻ VietinBank')).toHaveValue('5.000')
    await expect(dialog).toContainText('Đã khớp')

    await dialog.getByRole('button', { name: 'Xác nhận (Enter)' }).click()
    const result = page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })
    await expect(result).toBeVisible()
    await expect(result).toContainText('Voucher 20K - TGS Dokma (11 tờ)')
    await expect(result).toContainText('Quẹt thẻ VietinBank')
    await expect(result).toContainText('Khách thanh toán')
  })

  test('voucher lẻ mệnh giá: báo ngay dưới dòng, không cho xác nhận', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.keyboard.press('F9')
    const dialog = page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })
    await dialog.getByRole('textbox', { name: 'Số tiền Voucher 20K - TGS Dokma' }).fill('45000')
    await expect(dialog).toContainText('Phải là bội số của 20.000đ — gần nhất: 40.000đ')
    await expect(dialog.getByRole('button', { name: 'Xác nhận (Enter)' })).toBeDisabled()
  })

  // 6c4c9c6e (main): chi nhánh có QR thì màn bán ẩn dòng "Chuyển khoản" (hai dòng cùng mở một mã QR). Câu hỏi lại của
  // hình thức chuyển khoản vẫn được kiểm ở SplitDialog.test.tsx.
  test('có QR thì hộp nhiều hình thức không còn dòng Chuyển khoản, vẫn có QR', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.keyboard.press('F9')
    const dialog = page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })
    await expect(dialog.getByRole('checkbox', { name: 'QR VTB CT' })).toBeVisible()
    await expect(dialog.getByRole('checkbox', { name: 'Tiền mặt' })).toBeVisible()
    await expect(dialog.getByRole('checkbox', { name: 'Chuyển khoản' })).toHaveCount(0)
  })

  test('đang ở hộp tiền mặt thì chuyển sang nhiều hình thức được', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.keyboard.press('F7')
    await page.getByRole('dialog', { name: 'Thanh toán tiền mặt' }).getByRole('button', { name: 'Đa hình thức (F9)' }).click()
    await expect(page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })).toBeVisible()
  })
})
