import { expect, test } from '@playwright/test'

const period = 'from=2026-11-24&to=2026-11-25'

test('stock ledger preserves the linked period when opening a product card', async ({ page }) => {
  await page.goto('./stock-ledger?' + period)
  await expect(page.getByLabel('Từ ngày')).toHaveValue('24/11/2026')
  await expect(page.getByLabel('Đến ngày')).toHaveValue('25/11/2026')
  const row = page.locator('tbody tr').filter({ hasText: '100021001' })
  await expect(row).toContainText('22')
  await row.click()
  await expect(page).toHaveURL(/stock-card\?sku=100021001&from=2026-11-24&to=2026-11-25$/)
  await expect(page.getByLabel('Từ ngày')).toHaveValue('24/11/2026')
  await expect(page.getByLabel('Đến ngày')).toHaveValue('25/11/2026')
  await expect(page.locator('tbody tr').filter({ hasText: 'PN-0001' })).toContainText('25/11/2026')
  await expect(page.getByText('Tồn cuối kỳ:', { exact: true }).locator('..')).toContainText('22')
})

test('direct stock card binds the requested SKU and period to its data request', async ({ page }) => {
  const response = page.waitForResponse(res => {
    const url = new URL(res.url())
    return res.ok() && url.pathname.endsWith('/stock-card') && url.searchParams.get('sku') === '160219002'
      && url.searchParams.get('from') === '2026-11-24' && url.searchParams.get('to') === '2026-11-25'
  })
  await page.goto('./stock-card?sku=160219002&' + period)
  await response
  await expect(page.getByText('Đã chọn: 160219002')).toBeVisible()
  await expect(page.locator('tbody tr').filter({ hasText: 'BT-CN01-10001' })).toContainText('25/11/2026')
})
