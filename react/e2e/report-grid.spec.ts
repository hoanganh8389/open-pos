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
