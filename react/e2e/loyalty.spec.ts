import { expect, test, type Page } from '@playwright/test'
import { fakeCustomers } from '../src/mocks/fakeCustomers'
import { SKU, giftRows, openPromo, openSale, payCash, payable, scan } from './helpers'

// Điểm thành viên trên màn bán hàng (chương trình mẫu: src/mocks/fakeLoyalty.ts; sổ điểm mẫu theo hạng khách).

const customers = fakeCustomers()
const gold = customers.find((c) => c.memberLevel === 'gold')!
const goldNo = String(customers.indexOf(gold)).padStart(4, '0')
const panel = (page: Page) => page.getByRole('region', { name: 'Điểm thành viên' })

async function pickCustomer(page: Page, phone: string) {
  await page.keyboard.press('F4')
  const box = page.getByRole('combobox', { name: 'Tìm khách' })
  await box.fill(phone)
  await expect(page.getByRole('listbox').getByRole('option').first()).toBeVisible()
  await box.press('Enter')
  await openPromo(page)
}

test.describe('điểm thành viên', () => {
  test('chọn khách có hồ sơ: số dư, hạng, sắp hết hạn, điểm đơn này tích; bill in điểm', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400) // 325.000đ → 32 điểm × 1,5 (hạng Vàng)
    await pickCustomer(page, gold.phone)
    await expect(panel(page)).toContainText('Vàng')
    await expect(panel(page)).toContainText('Có 5.940 điểm') // 6.000 − 20 đã đổi − 40 quá hạn
    await expect(panel(page)).toContainText('80 điểm hết hạn ngày')
    await expect(panel(page)).toContainText('Đơn này tích +48 điểm (×1.5 hạng Vàng)')
    const result = await payCash(page)
    await expect(result).toContainText('Điểm tích đơn này+48')
    await expect(result).toContainText('Điểm còn (hạng Vàng)5.988')
  })

  test('đổi điểm lấy quà: dòng quà giá 0 trong giỏ, trừ điểm; đổi voucher thì bill in mã', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await pickCustomer(page, gold.phone)
    await panel(page).getByRole('button', { name: /Đổi điểm/ }).click()
    const dialog = page.getByRole('dialog', { name: 'Đổi điểm' })
    await dialog.getByRole('checkbox', { name: "Me n' Mil UHT 200ml" }).check()
    await dialog.getByRole('checkbox', { name: 'Voucher 50.000đ' }).check()
    await expect(dialog).toContainText('còn lại sau khi đổi: 5.340')
    await dialog.getByRole('button', { name: 'Xong' }).click()
    await expect(giftRows(page)).toContainText('100045001Z')
    await expect(panel(page)).toContainText('−600 điểm')
    const result = await payCash(page)
    await expect(result).toContainText('Điểm đã đổi−600')
    await expect(result).toContainText(/Voucher TGS50-[A-Z0-9]{8}50\.000/)
  })

  test('đổi khách thì bỏ phần đổi điểm của khách cũ; khách lẻ chỉ thấy điểm dự kiến', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await pickCustomer(page, gold.phone)
    await panel(page).getByRole('button', { name: /Đổi điểm/ }).click()
    await page.getByRole('dialog', { name: 'Đổi điểm' }).getByRole('checkbox', { name: "Me n' Mil UHT 200ml" }).check()
    await page.getByRole('dialog', { name: 'Đổi điểm' }).getByRole('button', { name: 'Xong' }).click()
    await expect(giftRows(page)).toHaveCount(1)
    await page.getByRole('button', { name: 'Bỏ chọn khách (về khách lẻ)' }).click()
    await expect(panel(page)).toContainText('Đơn này dự kiến tích +')
    await expect(panel(page)).toContainText('Chưa chọn khách')
    await expect(panel(page).getByRole('button', { name: /Đổi điểm/ })).toHaveCount(0)
    await expect(giftRows(page)).toHaveCount(0)
  })

  test('voucher đổi điểm: bấm Dùng ở khung điểm → giảm cả đơn, bill ghi đã dùng; mã đã dùng gõ vào báo lý do', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400) // 325.000đ
    await pickCustomer(page, gold.phone)
    await panel(page).getByRole('button', { name: `Dùng voucher VC50-${goldNo}` }).click()
    await expect(payable(page)).toContainText('275.000')
    await expect(panel(page).getByRole('button', { name: `Dùng voucher VC50-${goldNo}` })).toHaveText('Đang dùng')

    const promo = page.getByRole('region', { name: 'Khuyến mãi' })
    await promo.getByRole('textbox', { name: 'Mã giảm giá' }).fill(`vcda-${goldNo}`)
    await promo.getByRole('button', { name: 'Áp mã' }).click()
    await expect(promo).toContainText('Voucher đổi điểm không còn hiệu lực')
    await promo.getByRole('button', { name: `Bỏ mã VCDA-${goldNo}` }).click()

    const result = await payCash(page)
    await expect(result).toContainText('275.000')
    await expect(result).toContainText(`Đã dùng voucher VC50-${goldNo}`)
  })
})
