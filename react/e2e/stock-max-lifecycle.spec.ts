import { expect, test, type Page } from '@playwright/test'

// [2026-12-22] Đăng ký max (stock-max-existing / stock-max-new): bản đang soạn không mất khi chuyển tab; Đóng / Tạo phiếu khi còn
// thay đổi phải hỏi lại; tải lại trang khi còn thay đổi thì trình duyệt hỏi; Xuất Excel tab Phiếu cũ qua ExcelExportButton.
// Trên mã cũ: chuyển tab gỡ bộ soạn, quay lại phiếu trống, không hỏi.

test.use({ viewport: { width: 1366, height: 768 } })

async function openEditor(page: Page, route: string) {
  await page.goto(`./${route}`)
  const create = page.getByRole('button', { name: /Tạo phiếu/ })
  await expect(create).toBeVisible({ timeout: 30_000 })
  await create.click()
  const form = page.getByRole('region', { name: 'Soạn phiếu' })
  await expect(form).toBeVisible()
  return form
}

test('hàng có sẵn: chuyển tab giữ bản nháp, Đóng hỏi lại, Tiếp tục sửa giữ phiếu, bỏ thay đổi thì đóng', async ({ page }) => {
  const form = await openEditor(page, 'stock-max-existing')
  await form.getByLabel('Tiêu đề phiếu').fill('Max Tết e2e')
  await form.getByLabel('Ghi chú phiếu').fill('gấp trước Tết')

  await page.getByRole('tab', { name: 'Phiếu đăng ký' }).click()
  await expect(page.getByRole('region', { name: 'Soạn phiếu' })).toBeHidden()
  await page.getByRole('tab', { name: 'Phiếu cũ (website)' }).click()
  await expect(page.getByRole('alertdialog')).toHaveCount(0)
  await page.getByRole('tab', { name: 'Tạo phiếu' }).click()
  await expect(form.getByLabel('Tiêu đề phiếu')).toHaveValue('Max Tết e2e')
  await expect(form.getByLabel('Ghi chú phiếu')).toHaveValue('gấp trước Tết')

  await form.getByRole('button', { name: /Đóng/ }).click()
  const ask = page.getByRole('alertdialog', { name: 'Bỏ thay đổi chưa lưu?' })
  await expect(ask).toBeVisible()
  await ask.getByRole('button', { name: 'Tiếp tục sửa' }).click()
  await expect(ask).toBeHidden()
  await expect(form.getByLabel('Tiêu đề phiếu')).toHaveValue('Max Tết e2e')

  await form.getByRole('button', { name: /Đóng/ }).click()
  await page.getByRole('alertdialog', { name: 'Bỏ thay đổi chưa lưu?' }).getByRole('button', { name: 'Bỏ thay đổi' }).click()
  await expect(page.getByRole('region', { name: 'Soạn phiếu' })).toHaveCount(0)
  await expect(page.getByRole('tab', { name: 'Tạo phiếu' })).toHaveCount(0)
})

test('hàng mới: tải lại trang khi còn thay đổi thì trình duyệt hỏi; chuyển tab vẫn giữ dòng', async ({ page }) => {
  const form = await openEditor(page, 'stock-max-new')
  await form.getByLabel('Tên hàng dòng 1').fill('Sữa mới e2e')
  await form.getByLabel('Max dòng 1').fill('7')
  await page.getByRole('tab', { name: 'Phiếu cũ (website)' }).click()
  await page.getByRole('tab', { name: 'Tạo phiếu' }).click()
  await expect(form.getByLabel('Tên hàng dòng 1')).toHaveValue('Sữa mới e2e')

  let asked = ''
  page.once('dialog', async (d) => {
    asked = d.type()
    await d.dismiss()
  })
  // Huỷ hộp beforeunload thì lần tải lại không bao giờ xong: không chờ nó, chỉ chờ trình duyệt hỏi.
  void page.reload({ timeout: 5_000 }).catch(() => undefined)
  await expect.poll(() => asked).toBe('beforeunload')
  await expect(form.getByLabel('Tên hàng dòng 1')).toHaveValue('Sữa mới e2e')
})

test('tab Phiếu cũ: Xuất Excel tải đúng một tệp', async ({ page }) => {
  await page.goto('./stock-max-existing')
  await page.getByRole('tab', { name: 'Phiếu cũ (website)' }).click({ timeout: 30_000 })
  await expect(page.getByRole('button', { name: /^Xem phiếu cũ / }).first()).toBeVisible()
  const exportButton = page.getByRole('button', { name: /Xuất Excel/ }).first()
  const download = page.waitForEvent('download')
  await exportButton.click()
  const file = await download
  expect(file.suggestedFilename()).toMatch(/^dang-ky-max-hang-co-san-website-.*\.xlsx$/)
})
