import { expect, test, type Page } from '@playwright/test'
import { SKU, giftRows, openPromo, openSale, payCash, payable, rows, scan } from './helpers'

// Khuyến mãi trên màn bán hàng (chương trình mẫu: src/mocks/fakePromotions.ts). Luật chọn theo POS cũ.

async function confirmGiftReduction(page: Page, previous = '') {
  const dialog = page.getByRole('dialog', { name: /^Hạ quà:/ })
  const save = dialog.getByRole('button', { name: 'Hạ quà' })
  const reason = dialog.getByLabel('Lý do (bắt buộc)')
  await expect(reason).toHaveValue(previous)
  await reason.clear()
  await expect(save).toBeDisabled()
  await reason.fill('Quầy thiếu hàng lành')
  await save.click()
  await expect(dialog).toBeHidden()
}

const panel = (page: Page) => page.getByRole('region', { name: 'Khuyến mãi' })
const promoBox = (page: Page, name: RegExp) => panel(page).getByRole('checkbox', { name })
async function setQty(page: Page, sku: string, qty: number) {
  const box = page.getByRole('textbox', { name: `Số lượng ${sku}` })
  await box.fill(String(qty))
  await box.press('Enter')
}

test.describe('khuyến mãi', () => {
  test('đổi giá tự áp khi đủ điều kiện; bỏ tick thì về giá thường và không tự tick lại; bill có tiền giảm', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.blevit)
    await openPromo(page)
    await expect(payable(page)).toContainText('122.000')
    await setQty(page, SKU.blevit, 2)
    const box = promoBox(page, /Blevit Rice & Corn còn 110\.000/)
    await expect(box).toBeChecked()
    await expect(rows(page).first()).toContainText('KM −24.000')
    await expect(payable(page)).toContainText('220.000')

    await box.uncheck()
    await expect(payable(page)).toContainText('244.000')
    await expect(box).not.toBeChecked()

    await box.check()
    await expect(payable(page)).toContainText('220.000')
    const result = await payCash(page)
    await expect(result).toContainText('Đã chốt đơn')
    await expect(result).toContainText('220.000')
  })

  test('quà: tick chương trình quà → dòng quà giá 0 trong giỏ và trên bill', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await openPromo(page)
    await setQty(page, SKU.biomil400, 2)
    await promoBox(page, /Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng/).check()
    const gift = giftRows(page)
    await expect(gift).toContainText('100045001Z')
    await expect(payable(page)).toContainText('650.000')
    const result = await payCash(page)
    // Quà mã không gửi thuế (Nội bộ) tách sang bill Z, in kèm ngay sau bill chính
    await expect(result).toContainText('Số dòng hàng1')
    await expect(result).toContainText('PHIẾU HÀNG TẶNG (BILL Z)')
    await expect(result).toContainText('100045001Z')
  })

  test('hạ số quà tay (quầy thiếu hàng lành): không vượt mức chương trình, về 0 vẫn giữ dòng; server nhận đúng số', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await openPromo(page)
    await setQty(page, SKU.biomil400, 6)
    await promoBox(page, /Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng/).check()
    const gift = giftRows(page)
    const qty = page.getByRole('textbox', { name: 'Số lượng quà 100045001Z' })
    await expect(qty).toHaveValue('3')
    await qty.fill('9')
    await qty.press('Enter')
    await expect(qty).toHaveValue('3')
    await qty.fill('0')
    await qty.press('Enter')
    await confirmGiftReduction(page)
    await expect(gift).toContainText('Đã hạ 0/3')
    await qty.fill('1')
    await qty.press('Enter')
    await confirmGiftReduction(page, 'Quầy thiếu hàng lành')
    await expect(gift).toContainText('Đã hạ 1/3')
    const result = await payCash(page)
    await expect(result).toContainText('Đã chốt đơn')
    await expect(result).toContainText('100045001Z')
  })

  test('kho quà chung: quà đơn và quà dòng chia chung quyền lợi; bỏ quà đơn thì quà dòng được đủ suất', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await openPromo(page)
    await setQty(page, SKU.biomil400, 4) // 1.300.000đ
    await promoBox(page, /Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng/).check()
    await promoBox(page, /Đơn từ 1\.000\.000đ tặng Hipp/).check()
    // Ngân sách 1.300.000đ: quà đơn tiêu 1.000.000đ trước, còn 300.000đ không đủ 1 suất Me n Mil (2 lon = 650.000đ).
    const hipp = page.getByRole('textbox', { name: 'Số lượng quà 110123010Z' })
    const menmil = page.getByRole('textbox', { name: 'Số lượng quà 100045001Z' })
    await expect(hipp).toHaveValue('1')
    await expect(menmil).toHaveValue('0')
    await expect(rows(page).filter({ hasText: '100045001Z' })).toContainText('Kho quà chung còn 0/2')
    await hipp.fill('0')
    await hipp.press('Enter')
    await confirmGiftReduction(page)
    await expect(menmil).toHaveValue('2')
    const result = await payCash(page)
    await expect(result).toContainText('Đã chốt đơn')
    await expect(result).toContainText('100045001Z')
    await expect(result).not.toContainText('110123010Z')
  })

  test('chọn 1 trong 2 quà: tick quà kia thì thay quà cũ', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.dielac110) // 1 Lốc_4
    await openPromo(page)
    const boxes = panel(page).getByRole('checkbox', { name: /Mua 1 lốc Dielac 110ml chọn 1 trong 2 quà/ })
    await expect(boxes).toHaveCount(2)
    await boxes.nth(0).check()
    await expect(giftRows(page)).toHaveCount(1)
    const first = await giftRows(page).locator('td').nth(1).textContent()
    await boxes.nth(1).check()
    await expect(boxes.nth(0)).not.toBeChecked()
    await expect(giftRows(page)).toHaveCount(1)
    await expect(giftRows(page).locator('td').nth(1)).not.toHaveText(first ?? '')
  })

  test('mã giảm giá: mã đúng giảm tiền, mã sai báo lý do, bỏ mã thì về giá cũ', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400) // 325.000
    await openPromo(page)
    const code = panel(page).getByRole('textbox', { name: 'Mã giảm giá' })
    await code.fill('vc5')
    await code.press('Enter')
    await expect(panel(page)).toContainText('Voucher 5% tối đa 30.000đ')
    await expect(payable(page)).toContainText('308.750') // 5% = 16.250
    await code.fill('KHONGCO')
    await code.press('Enter')
    await expect(panel(page)).toContainText('Mã giảm giá không tồn tại hoặc đã hết hạn')
    await panel(page).getByRole('button', { name: 'Bỏ mã VC5' }).click()
    await expect(payable(page)).toContainText('325.000')
  })

  test('mua đủ 3 hộp sữa nhỏ tặng hộp rẻ nhất: tách 1 hộp thành quà, chỉ trả 2 hộp', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.dielac110)
    await openPromo(page)
    await page.getByRole('combobox', { name: `ĐVT ${SKU.dielac110}` }).selectOption('Hộp')
    await setQty(page, SKU.dielac110, 3)
    await promoBox(page, /Mua đủ 3 hộp sữa nhỏ tặng hộp rẻ nhất/).check()
    await expect(rows(page).first()).toContainText('TẶNGKM −8.750') // 1 hộp rẻ nhất thành quà: dòng có nhãn TẶNG, giảm đúng 1 hộp
    await expect(payable(page)).toContainText('17.500') // 2 × 8.750
    await expect(await payCash(page)).toContainText('Đã chốt đơn')
  })
  test('bấm Thanh toán mà chưa xem khuyến mãi: tự mở bảng chọn quà; tick dòng quà, Enter = tiến hành thanh toán', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await setQty(page, SKU.biomil400, 2)
    await page.keyboard.press('F7')
    const table = page.getByRole('dialog', { name: 'Chọn quà tặng / giá khuyến mãi' })
    await expect(table).toBeVisible()
    await expect(table).toContainText('dòng khuyến mãi')
    const giftRow = table.locator('tbody tr').filter({ hasText: 'TẶNG' }).first()
    await giftRow.click()
    await expect(table.getByRole('status')).toContainText('Đã áp khuyến mãi')
    await expect(giftRows(page)).toHaveCount(1)
    // Hộp chặn Enter nửa giây đầu (Enter vừa mở hộp không được bấm luôn thanh toán — như POS cũ).
    await expect(table.getByRole('button', { name: 'Tiến hành thanh toán' })).toBeEnabled()
    await page.waitForTimeout(600)
    await table.getByLabel('Lọc khuyến mãi').press('Enter')
    await expect(page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })).toBeVisible()
  })
})
