import { expect, test } from '@playwright/test'
import { SKU, openSale, payCash, payable, rows, scan } from './helpers'

// ĐVT bán + cổng kiểm giỏ trước khi thanh toán (luật POS cũ, docs GIA_VA_DON_VI_TINH.md §4, §10).

test.describe('đơn vị tính', () => {
  test('quét vào giỏ theo ĐVT bán chính; đổi ĐVT thì giá theo ĐVT mới; bill ghi đúng ĐVT', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.dielac110)
    const unit = page.getByRole('combobox', { name: `ĐVT ${SKU.dielac110}` })
    await expect(unit).toHaveValue('Lốc_4')
    await expect(payable(page)).toContainText('35.000')

    await page.getByRole('textbox', { name: `Số lượng ${SKU.dielac110}` }).fill('3')
    await page.getByRole('textbox', { name: `Số lượng ${SKU.dielac110}` }).press('Enter')
    await unit.selectOption('Hộp')
    await expect(payable(page)).toContainText('26.250') // 3 hộp × 8.750

    // Quét lần nữa: thêm dòng Lốc_4 mới, không cộng vào dòng Hộp
    await scan(page, SKU.dielac110)
    await expect(rows(page)).toHaveCount(2)
    await expect(payable(page)).toContainText('61.250')

    const result = await payCash(page)
    await expect(result).toContainText('Đã chốt đơn')
    // Bill in SL / đơn giá theo ĐVT lúc bán
    await expect(result).toContainText(`${SKU.dielac110} · Hộp`)
    await expect(result).toContainText(`${SKU.dielac110} · Lốc_4`)
  })

  // NT-BH-022 (17/11/2026): ĐVT chưa có giá ở cửa hàng thì không bán — dòng ghi chú, thanh toán bị chặn.
  test('ĐVT chưa khai giá: dòng ghi chú, thanh toán bị chặn', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.dielac180)
    await page.getByRole('combobox', { name: `ĐVT ${SKU.dielac180}` }).selectOption('Thùng_48')
    await expect(rows(page).first()).toContainText('chưa khai giá')
    await page.keyboard.press('F7')
    await expect(page.getByText('chưa có giá ở cửa hàng — báo kế toán khai giá')).toBeVisible()
    await expect(page.getByRole('dialog', { name: /Thanh toán/ })).toHaveCount(0)
  })

  test('cổng kiểm giỏ: 1 thùng mà tồn 35 hộp → tự hạ xuống lốc, báo, bấm lại mới thanh toán', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.dielacChuoi)
    await page.getByRole('combobox', { name: `ĐVT ${SKU.dielacChuoi}` }).selectOption('Thùng_48')
    await page.keyboard.press('F7')
    const report = page.getByRole('dialog', { name: 'Giỏ vừa được cập nhật theo tồn & giá mới nhất' })
    await expect(report).toBeVisible()
    await expect(report).toContainText('không đủ 1 "Thùng_48", chuyển sang "Lốc_4"')
    await expect(report).toContainText('Số lượng 12 → 8 Lốc_4')
    await report.getByRole('button', { name: 'Đã hiểu' }).click()

    await expect(page.getByRole('combobox', { name: `ĐVT ${SKU.dielacChuoi}` })).toHaveValue('Lốc_4')
    await expect(payable(page)).toContainText('352.000') // 8 lốc × 44.000
    await expect(await payCash(page)).toContainText('Đã chốt đơn')
  })

  test('quét thêm vượt tồn: chặn ngay, nói rõ hoá đơn nào đang giữ (POS cũ §10.10)', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil800) // tồn 5 lon
    const qty = page.getByRole('textbox', { name: `Số lượng ${SKU.biomil800}` })
    await qty.fill('5')
    await qty.press('Enter')
    await expect(rows(page).first().getByRole('cell').nth(6)).toHaveText('5') // cột SL tồn đã tải (bảng 13 cột như màn cũ)
    await page.getByRole('button', { name: 'Thêm hoá đơn' }).click()
    await scan(page, SKU.biomil800)
    await expect(page.getByText('Đã lấy hết tồn Biomil Plus 1 800g vào giỏ (tồn 5) — Hoá đơn 1 đang giữ 5.')).toBeVisible()
    await expect(rows(page)).toHaveCount(0)
  })

  test('cổng kiểm giỏ: tồn đã bị hoá đơn khác giữ hết → chặn, bỏ dòng được', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil800) // tồn 5 lon
    await page.getByRole('button', { name: 'Thêm hoá đơn' }).click()
    await scan(page, SKU.biomil800)
    // Hoá đơn 1 nâng lên 5 sau khi hoá đơn 2 đã có hàng → chỉ cổng kiểm giỏ bắt được
    await page.getByRole('tab', { name: /Hóa đơn 1/ }).click()
    const qty = page.getByRole('textbox', { name: `Số lượng ${SKU.biomil800}` })
    await qty.fill('5')
    await qty.press('Enter')
    await page.getByRole('tab', { name: /Hóa đơn 2/ }).click()
    await page.keyboard.press('F7')
    const report = page.getByRole('dialog', { name: 'Có hàng không bán được' })
    await expect(report).toContainText('đang bị hoá đơn khác giữ hết 5')
    await report.getByRole('button', { name: 'Bỏ các dòng không bán được' }).click()
    await expect(rows(page)).toHaveCount(0)
  })
})
