import { expect, test, type Page } from '@playwright/test'
import { SKU, openSale, payCash, payable, rows, scan } from './helpers'

// Khuyến mãi trên màn bán hàng (chương trình mẫu: src/mocks/fakePromotions.ts). Luật chọn theo POS cũ.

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
    await setQty(page, SKU.biomil400, 2)
    await promoBox(page, /Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng/).check()
    const gift = rows(page).filter({ hasText: 'Quà' })
    await expect(gift).toContainText('100045001Z')
    await expect(payable(page)).toContainText('650.000')
    const result = await payCash(page)
    await expect(result).toContainText('Số dòng hàng2')
    await expect(result).toContainText('100045001Z')
  })

  test('chọn 1 trong 2 quà: tick quà kia thì thay quà cũ', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.dielac110) // 1 Lốc_4
    const boxes = panel(page).getByRole('checkbox', { name: /Mua 1 lốc Dielac 110ml chọn 1 trong 2 quà/ })
    await expect(boxes).toHaveCount(2)
    await boxes.nth(0).check()
    await expect(rows(page).filter({ hasText: 'Quà' })).toHaveCount(1)
    const first = await rows(page).filter({ hasText: 'Quà' }).locator('td').nth(1).textContent()
    await boxes.nth(1).check()
    await expect(boxes.nth(0)).not.toBeChecked()
    await expect(rows(page).filter({ hasText: 'Quà' })).toHaveCount(1)
    await expect(rows(page).filter({ hasText: 'Quà' }).locator('td').nth(1)).not.toHaveText(first ?? '')
  })

  test('mã giảm giá: mã đúng giảm tiền, mã sai báo lý do, bỏ mã thì về giá cũ', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400) // 325.000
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
    await page.getByRole('combobox', { name: `ĐVT ${SKU.dielac110}` }).selectOption('Hộp')
    await setQty(page, SKU.dielac110, 3)
    await promoBox(page, /Mua đủ 3 hộp sữa nhỏ tặng hộp rẻ nhất/).check()
    await expect(rows(page).first()).toContainText('Tặng 1 Hộp')
    await expect(payable(page)).toContainText('17.500') // 2 × 8.750
    await expect(await payCash(page)).toContainText('Đã chốt đơn')
  })
})
