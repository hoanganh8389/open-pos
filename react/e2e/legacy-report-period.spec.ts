import { expect, test } from '@playwright/test'

const from = '2020-01-01'
const to = '2020-01-02'

for (const [route, endpoint] of [
  ['sales-summary', 'sales-summary'],
  ['sales-collection', 'collections'],
  ['category-sales', 'by-category'],
  ['daily-sales', 'daily'],
]) {
  test(route + ' restores the period from a legacy link', async ({ page }) => {
    const response = page.waitForResponse(result => {
      const url = new URL(result.url())
      if (!result.ok() || !url.pathname.endsWith('/pos/reports/' + endpoint)) return false
      return endpoint === 'daily' || (url.searchParams.get('from') === from && url.searchParams.get('to') === to)
    })
    await page.goto('./' + route + '?from=' + from + '&to=' + to)
    // Ô ngày hiển thị dd/mm/yyyy từ 9c0e18c3 (main); yêu cầu báo cáo vẫn gửi YYYY-MM-DD (kiểm ở response trên).
    await expect(page.getByLabel('Từ ngày')).toHaveValue('01/01/2020')
    await expect(page.getByLabel('Đến ngày')).toHaveValue('02/01/2020')
    await response
    if (endpoint === 'daily') {
      await expect(page.getByRole('table').locator('tbody tr td:nth-child(2)')).toHaveText(['01/01/2020', '02/01/2020'])
    }
  })
}
