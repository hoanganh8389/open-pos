// [2026-12-31 Võ Hoàng] Màn "Hộp thư và đối soát" (shop chế độ local): đủ ba khối, gửi lại dòng hỏng bằng bàn phím qua hộp xác nhận,
// đánh dấu đã xem phiếu BH10 quá tồn, ba khổ màn không tràn ngang (đóng góp)
import { expect, test } from '@playwright/test'

const VIEWPORTS = [
  { width: 390, height: 844 },
  { width: 768, height: 1024 },
  { width: 1366, height: 768 },
]

test('ba khối: hộp thư (chờ kế toán / hỏng), đối soát có giải thích, phiếu BH10 quá tồn', async ({ page }) => {
  await page.goto('./local-sync')
  await expect(page.getByRole('heading', { name: 'Hộp thư và đối soát' })).toBeVisible({ timeout: 30_000 })
  const outbox = page.getByRole('region', { name: 'Hộp thư đi' })
  await expect(outbox.getByRole('status', { name: 'Số dòng hộp thư' })).toContainText('Chờ kế toán: 1')
  await expect(outbox.locator('tbody tr[data-outbox="dead"]')).toContainText('CN01.BW00002')
  const rec = page.getByRole('region', { name: 'Đối soát đêm' })
  await expect(rec.getByRole('article', { name: 'Phiếu BH10 bán quá tồn' })).toContainText('Làm gì:')
  await expect(rec.getByRole('article', { name: 'Hộp thư hỏng' })).toContainText('Lỗi')
  const rv = page.getByRole('region', { name: 'Phiếu BH10 bán quá tồn' })
  await expect(rv.locator('tbody tr')).toContainText(['BH10.0001'])
})

test('bàn phím: Gửi lại → hộp xác nhận (Huỷ nhận focus), Esc giữ nguyên, Enter trên nút Gửi lại thì gửi', async ({ page }) => {
  await page.goto('./local-sync')
  const outbox = page.getByRole('region', { name: 'Hộp thư đi' })
  const replay = outbox.getByRole('button', { name: 'Gửi lại đơn CN01.BW00002' })
  await replay.focus()
  await page.keyboard.press('Enter')
  const dialog = page.getByRole('alertdialog')
  await expect(dialog).toContainText('Gửi lại đơn CN01.BW00002?')
  await expect(dialog.getByRole('button', { name: 'Huỷ' })).toBeFocused()
  await page.keyboard.press('Escape')
  await expect(dialog).toBeHidden()
  await expect(outbox.locator('tbody tr[data-outbox="dead"]')).toHaveCount(1)
  await replay.click()
  await dialog.getByRole('button', { name: 'Gửi lại' }).focus()
  await page.keyboard.press('Enter')
  await expect(page.getByText('Đơn CN01.BW00002 đã về hàng chờ gửi.')).toBeVisible()
  await expect(outbox.locator('tbody tr[data-outbox="dead"]')).toHaveCount(0)
})

test('Đã xem: dòng rời danh sách chờ xem, bộ lọc Đã xem còn thấy', async ({ page }) => {
  await page.goto('./local-sync')
  const rv = page.getByRole('region', { name: 'Phiếu BH10 bán quá tồn' })
  await rv.getByRole('button', { name: 'Đã xem 100021001 phiếu BH10.0001' }).click()
  await expect(rv.getByText('Không còn dòng chờ xem.')).toBeVisible()
  await rv.getByLabel('Lọc dòng chờ xem').selectOption('seen')
  await expect(rv.locator('tbody tr[data-review="seen"]')).toContainText('BH10.0001')
})

for (const vp of VIEWPORTS) {
  test(`khổ ${vp.width}×${vp.height}: trang không tràn ngang`, async ({ page }) => {
    await page.setViewportSize(vp)
    await page.goto('./local-sync')
    await expect(page.getByRole('region', { name: 'Phiếu BH10 bán quá tồn' }).locator('tbody tr')).toHaveCount(1, { timeout: 30_000 })
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)
    expect(overflow).toBeLessThanOrEqual(1)
    await page.screenshot({ path: test.info().outputPath(`local-sync-${vp.width}.png`), fullPage: true })
  })
}
