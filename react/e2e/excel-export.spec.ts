import { readFile } from 'node:fs/promises'
import { expect, test, type Page } from '@playwright/test'
import { read, utils } from 'xlsx'
import { openSale, payCash, scan, SKU } from './helpers'

async function exportRows(page: Page, sheet: string, filename: RegExp) {
  const pending = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Xuất Excel' }).click()
  const download = await pending
  expect(download.suggestedFilename()).toMatch(filename)
  const workbook = read(await readFile(await download.path()), { type: 'buffer' })
  expect(workbook.SheetNames).toEqual([sheet])
  return utils.sheet_to_json<(string | number)[]>(workbook.Sheets[sheet]!, { header: 1 })
}

test('orders export only the order matching the column filter', async ({ page }) => {
  await openSale(page)
  await scan(page, SKU.kun)
  const result = await payCash(page)
  const code = (await result.getByRole('heading').textContent())!.match(/\d{5}BT\d+/)![0]
  await result.getByRole('button', { name: /Bán đơn mới/ }).click()
  await scan(page, SKU.kun)
  const second = await payCash(page)
  await second.getByRole('button', { name: /Bán đơn mới/ }).click()
  await page.getByRole('navigation', { name: 'Menu POS' }).getByRole('link', { name: 'Đơn hàng', exact: true }).click()
  const rows = page.locator('tbody tr')
  await expect(rows.filter({ hasText: code })).toHaveCount(1)
  expect(await rows.count()).toBeGreaterThan(1)
  await page.getByLabel('Lọc mã đơn').fill(code)
  await expect(rows).toHaveCount(1)
  const exported = await exportRows(page, 'Đơn hàng', /^don-hang-.*\.xlsx$/)
  expect(exported.slice(1, -1).map(row => row[1])).toEqual([code])
  expect(exported.at(-1)?.slice(5, 9)).toEqual(exported[1]?.slice(5, 9))
})

test('customers export the filtered name and preserve the phone as text', async ({ page }) => {
  await page.goto('./customers')
  const rows = page.locator('tbody tr')
  const name = await rows.first().locator('td').nth(0).innerText()
  await page.getByLabel('Lọc tên').fill(name)
  const phones = rows.locator('td:nth-child(2)')
  await expect(phones).toHaveCount(1)
  const exported = await exportRows(page, 'Khách hàng', /^khach-hang-.*\.xlsx$/)
  expect(exported.slice(1)).toHaveLength(1)
  expect(exported[1]?.slice(1, 3)).toEqual([name, await phones.innerText()])
})

test('payments export only the selected page and include its numeric total', async ({ page }) => {
  await page.goto('./payments')
  await page.getByRole('navigation', { name: 'Phân trang' }).getByRole('button', { name: '2', exact: true }).click()
  await expect(page.getByText(/Trang 2 \/ 2/)).toBeVisible()
  const ids = page.locator('tbody tr td:nth-child(4)')
  await expect(ids).toHaveCount(7)
  const exported = await exportRows(page, 'Giao dịch', /^giao-dich-vietinbank-.*\.xlsx$/)
  const transactions = exported.slice(1, -1)
  expect(transactions.map(row => row[3])).toEqual(await ids.allTextContents())
  expect(exported.at(-1)?.slice(1, 3)).toEqual(['Tổng', transactions.reduce((sum, row) => sum + Number(row[2]), 0)])
})
