import { expect, test } from '@playwright/test'
import { SKU, openSale, scan } from './helpers'

// Thanh toán nhiều hình thức (F8), luật POS cũ pos-split-payment.js.

test.describe('thanh toán nhiều hình thức', () => {
  test('tiền mặt + voucher 20K + thẻ: phần chênh tự dồn, voucher đếm tờ, khớp mới cho xác nhận, bill ghi từng hình thức', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400) // 325.000
    await page.keyboard.press('F8')
    const dialog = page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })
    await expect(dialog).toBeVisible()
    const amount = (name: string) => dialog.getByRole('textbox', { name: `Số tiền ${name}` })
    const tick = (name: string) => dialog.getByRole('checkbox', { name: new RegExp(`^${name}`) })

    // Mở ra: cả tổng ở dòng cân bằng (quẹt thẻ)
    await expect(amount('Quẹt thẻ VietinBank')).toHaveValue('325.000')
    await amount('Tiền mặt').fill('100000')
    await expect(amount('Quẹt thẻ VietinBank')).toHaveValue('225.000')

    await tick('Quẹt thẻ VietinBank').uncheck()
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
    await page.keyboard.press('F8')
    const dialog = page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })
    await dialog.getByRole('textbox', { name: 'Số tiền Voucher 20K - TGS Dokma' }).fill('45000')
    await expect(dialog).toContainText('Phải là bội số của 20.000đ — gần nhất: 40.000đ')
    await expect(dialog.getByRole('button', { name: 'Xác nhận (Enter)' })).toBeDisabled()
  })

  test('chuyển khoản phải hỏi lại (tiền về tài khoản công ty tổng); Huỷ thì không chọn', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.keyboard.press('F8')
    const dialog = page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })
    const transfer = dialog.getByRole('checkbox', { name: 'Chuyển khoản' })
    await transfer.click()
    const ask = page.getByRole('alertdialog', { name: 'Chọn "Chuyển khoản"?' })
    await expect(ask).toContainText('TÀI KHOẢN CÔNG TY TỔNG')
    await ask.getByRole('button', { name: 'Huỷ' }).click()
    await expect(transfer).not.toBeChecked()
    await transfer.click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Đúng, chọn hình thức này' }).click()
    await expect(transfer).toBeChecked()
  })

  test('đang ở hộp tiền mặt thì chuyển sang nhiều hình thức được', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.keyboard.press('F9')
    await page.getByRole('dialog', { name: 'Thanh toán tiền mặt' }).getByRole('button', { name: 'Nhiều hình thức (F8)' }).click()
    await expect(page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })).toBeVisible()
  })
})
