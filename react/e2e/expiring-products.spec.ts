// [2026-12-22] Màn "Theo dõi sản phẩm" (thay pos-expiring.php): bàn phím, Excel tải về thật, ba khổ màn (khung + hộp chi tiết).
import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'
import { read, utils } from 'xlsx'

const VIEWPORTS = [
  { width: 390, height: 844 },
  { width: 768, height: 1024 },
  { width: 1366, height: 768 },
]

test('bàn phím: lọc cột, mở chi tiết bằng Enter, Esc đóng và trả focus', async ({ page }) => {
  await page.goto('./expiring-products')
  await expect(page.getByRole('heading', { name: 'Theo dõi sản phẩm' })).toBeVisible({ timeout: 30_000 })
  const rows = page.locator('tbody tr')
  await expect(rows).toHaveCount(7)
  await page.getByLabel('Lọc SKU').focus()
  await page.keyboard.type('100021001')
  await expect(rows).toHaveCount(1)
  // Tab từ ô lọc cuối (HSD) tới nút kính lúp của dòng đầu.
  await page.getByLabel('Lọc HSD', { exact: true }).focus()
  await page.keyboard.press('Tab')
  const opener = page.getByRole('button', { name: 'Xem chi tiết hạn dùng Sữa Biomil Plus 1 400g' })
  await expect(opener).toBeFocused()
  await page.keyboard.press('Enter')
  const dialog = page.getByRole('dialog')
  await expect(dialog).toContainText('3 sản phẩm trên 2 mốc HSD')
  await expect(dialog.getByRole('listitem')).toHaveText([/19\/12\/2026.*Đã quá hạn 3 ngày/, /05\/01\/2027.*Còn 14 ngày/])
  await page.keyboard.press('Escape')
  await expect(dialog).toBeHidden()
  await expect(opener).toBeFocused()
})

test('Excel: tải đúng tên, dòng đang hiện, SKU giữ số 0 đầu, dòng tổng', async ({ page }) => {
  await page.goto('./expiring-products')
  await expect(page.locator('tbody tr')).toHaveCount(7, { timeout: 30_000 })
  await page.getByLabel('Lọc giá bán').fill('32.000')
  await expect(page.locator('tbody tr')).toHaveCount(1)
  const pending = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Xuất Excel' }).click()
  const download = await pending
  expect(download.suggestedFilename()).toMatch(/^thong-ke-san-pham-han-dung-\d{2}-\d{2}-\d{4}\.xlsx$/)
  const wb = read(await readFile((await download.path())!), { type: 'buffer' })
  expect(wb.SheetNames).toEqual(['Dữ liệu'])
  const sheet = wb.Sheets['Dữ liệu']!
  const rows = utils.sheet_to_json<(string | number)[]>(sheet, { header: 1, defval: '' })
  expect(rows).toEqual([
    ['#', 'SKU', 'Sản phẩm', 'Giá', 'SL', 'Tồn max', 'HSD'],
    [1, '0089000123', 'Bánh quy Cosy 240g', 32000, 10, 12, '30/12/2026'],
    [1, '', '', '', 10, 12, ''],
  ])
  expect(sheet['B2'].t).toBe('s')
})

test('Bộ lọc HSD "Có HSD" bỏ sản phẩm không có hạn dùng; nhóm chiến lược lọc được', async ({ page }) => {
  await page.goto('./expiring-products')
  await expect(page.locator('tbody tr')).toHaveCount(7, { timeout: 30_000 })
  const request = page.waitForRequest((r) => r.url().includes('/expiring-products') && r.url().includes('hsd_filter=has_hsd'))
  await page.getByLabel('Bộ lọc HSD').selectOption('has_hsd')
  await request
  await expect(page.locator('tbody tr')).toHaveCount(6)
  await expect(page.getByText('Khăn giấy Pulppy')).toHaveCount(0)
  await page.getByLabel('Chọn nhóm SG01 - Sữa bột').check()
  await expect(page.locator('tbody tr')).toHaveCount(2)
  await page.getByRole('button', { name: /Xóa bộ lọc cột/ }).click()
  await expect(page.locator('tbody tr')).toHaveCount(6)
})

for (const vp of VIEWPORTS) {
  test(`hộp chi tiết nằm trong khổ ${vp.width}×${vp.height}`, async ({ page }) => {
    await page.setViewportSize(vp)
    await page.goto('./expiring-products')
    await expect(page.locator('tbody tr')).toHaveCount(7, { timeout: 30_000 })
    await page.screenshot({ path: test.info().outputPath(`expiring-page-${vp.width}.png`), fullPage: true })
    await page.getByRole('button', { name: 'Xem chi tiết hạn dùng Bột ăn dặm Gerber' }).click()
    const box = await page.getByRole('dialog').boundingBox()
    expect(box!.x).toBeGreaterThanOrEqual(0)
    expect(box!.x + box!.width).toBeLessThanOrEqual(vp.width + 1)
    await expect(page.getByRole('dialog').getByRole('listitem').first()).toContainText('22/12/2026')
    await page.screenshot({ path: test.info().outputPath(`expiring-${vp.width}.png`), fullPage: true })
  })
}
