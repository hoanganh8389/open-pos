import { expect, test } from '@playwright/test'

test('the legacy transfer request link loads the specified draft', async ({ page }) => {
  await page.goto('./transfer-request-form?edit_po_id=71')
  await expect(page.getByRole('heading', { name: 'Sửa phiếu đề nghị điều chuyển' })).toBeVisible()
  await expect(page.getByText('Sữa nước B 180ml', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Lưu thay đổi' })).toBeEnabled()
})

test('the legacy cash transfer link loads an editable record and its amount', async ({ page }) => {
  await page.goto('./money-transfer-create?edit_ct_id=11')
  await expect(page.getByRole('heading', { name: 'Sửa phiếu chuyển tiền' })).toBeVisible()
  await expect(page.getByLabel('Số tiền (VND) *')).toHaveValue('3.500.000')
  await expect(page.getByRole('button', { name: 'Cập nhật phiếu' })).toBeEnabled()
})
