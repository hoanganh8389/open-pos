import { readFile } from 'node:fs/promises'
import { expect, test } from '@playwright/test'
import { read, utils } from 'xlsx'

test('daily report: keyboard sort, filtered totals and the exported workbook agree', async ({ page }) => {
  await page.goto('./daily-sales')
  await page.getByRole('button', { name: '7 ngày', exact: true }).click()
  const grid = page.getByRole('table')
  const dates = grid.locator('tbody tr td:nth-child(2)')
  await expect(dates).toHaveCount(7)
  const original = await dates.allTextContents()
  const dateKey = (date: string) => date.split('/').reverse().join('-')
  const ascending = [...original].sort((a, b) => dateKey(a).localeCompare(dateKey(b)))
  const sort = grid.getByRole('button', { name: 'Ngày', exact: true })
  await sort.press('Enter')
  await expect(dates).toHaveText(ascending)
  await sort.press('Enter')
  await expect(dates).toHaveText([...ascending].reverse())
  const filter = grid.getByLabel('Lọc ngày')
  await filter.fill(ascending[2]!)
  await expect(dates).toHaveText([ascending[2]!])
  await expect(grid.getByTestId('tong-qty')).toHaveText(await grid.locator('tbody tr td:nth-child(3)').innerText())
  await filter.clear()
  await expect(dates).toHaveCount(7)
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Xuất Excel' }).click()
  const workbook = read(await readFile(await (await download).path()), { type: 'buffer' })
  const sheet = workbook.Sheets[workbook.SheetNames[0]!]!
  const rows = utils.sheet_to_json<(number | string)[]>(sheet, { header: 1 })
  expect(rows.slice(1, -1).map(row => row[1])).toEqual([...ascending].reverse())
  expect(rows.at(-1)?.[2]).toBe(rows.slice(1, -1).reduce((sum, row) => sum + Number(row[2]), 0))
  await sort.press('Enter')
  await expect(dates).toHaveText(original)
})


test('linked internal transfer report exports the visible counterparty, status and amount', async ({ page }) => {
  const year = new Date().getFullYear()
  const params = new URLSearchParams({ from: year + '-01-01', to: year + '-12-31', direction: 'in', status: 'pending' })
  await page.goto('./internal-transfer-report?' + params)
  const grid = page.getByRole('table')
  const ticket = grid.getByRole('row').filter({ hasText: 'CK2611-0002' })
  await expect(ticket).toContainText('Kho tổng · Kho chính')
  await expect(ticket).toContainText('Chờ nhận')
  await expect(grid.getByText('CK2611-0001')).toHaveCount(0)

  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Xuất Excel' }).click()
  const workbook = read(await readFile(await (await download).path()), { type: 'buffer' })
  const sheet = workbook.Sheets['Chuyển kho']!
  const rows = utils.sheet_to_json<(number | string)[]>(sheet, { header: 1 })
  expect(rows.slice(1).map(row => [row[2], row[4], row[10], row[14]])).toEqual([
    ['CK2611-0002', 'Kho tổng · Kho chính', 3200000, 'Chờ nhận'],
  ])
})
