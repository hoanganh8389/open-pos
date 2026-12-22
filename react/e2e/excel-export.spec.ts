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

test('stock card exports the selected SKU, period and running stock quantities', async ({ page }) => {
  await page.goto('./stock-card')
  const sku = '100021001'
  const from = '2026-11-24'
  const to = '2026-11-25'
  // 9c0e18c3 (main): ô ngày dùng chung hiển thị và nhận dd/mm/yyyy; tên tệp vẫn theo YYYY-MM-DD.
  await page.getByLabel('Từ ngày').fill('24/11/2026')
  await page.getByLabel('Đến ngày').fill('25/11/2026')
  await page.getByLabel('Mã hàng', { exact: true }).fill(sku)
  await page.getByRole('option', { name: new RegExp(sku) }).click()
  await expect(page.getByRole('cell', { name: 'PN-0001', exact: true })).toBeVisible()
  const exported = await exportRows(page, 'Thẻ kho', new RegExp('^the-kho-chi-tiet-' + sku + '-' + from + '-' + to + '-'))
  expect(exported[1]?.slice(3)).toEqual(['Tồn đầu kỳ', '', '', 20])
  expect(exported.slice(2).map(row => [row[2], row[4], row[5], row[6]])).toEqual([
    ['PN-0001', 5, '', 25],
    ['BT-CN01-10001', '', 2, 23],
    ['DCSHOP2-261125-AB12C', '', 1, 22],
  ])
  expect(exported[2]?.[1]).toContain('25/11/2026')
})

test('stock ledger exports the filtered SKU with numeric stock balances', async ({ page }) => {
  await page.goto('./stock-ledger')
  await expect(page.locator('tbody tr')).toHaveCount(2)
  await page.getByLabel('Lọc mã hàng').fill('100021001')
  await expect(page.locator('tbody tr')).toHaveCount(1)
  const [header, row, ...other] = await exportRows(page, 'Sổ kho', /^so-kho-theo-mat-hang-/)
  expect(other).toEqual([])
  expect(row?.slice(1, 3)).toEqual(['100021001', 'Biomil Plus 1 400g'])
  expect(row?.[header!.indexOf('Tồn đầu')]).toBe(20)
  expect(row?.[header!.indexOf('Tồn cuối')]).toBe(22)
})

test('transfer report exports only outbound rows for the selected period', async ({ page }) => {
  await page.goto('./internal-transfer-report')
  const today = await page.getByLabel('Đến ngày').inputValue()
  await page.getByLabel('Từ ngày').fill(today)
  // Ô ngày hiển thị dd/mm/yyyy (9c0e18c3); tên tệp xuất dùng YYYY-MM-DD.
  const iso = today.split('/').reverse().join('-')
  await page.getByLabel('Hướng').selectOption('out')
  await page.getByRole('button', { name: 'Lọc', exact: true }).click()
  await expect(page.locator('tbody tr td:nth-child(4)')).toHaveText(['Xuất kho', 'Xuất kho'])
  const exported = await exportRows(page, 'Chuyển kho', new RegExp('^bao-cao-chuyen-kho-noi-bo-' + iso + '-' + iso + '-'))
  const rows = exported.slice(1)
  expect(rows.map(row => [row[2], row[3], row[5], row[8]])).toEqual([
    ['CK2611-0001', 'Xuất kho', '100021001', 6],
    ['CK2611-0001', 'Xuất kho', '100021002', 48],
  ])
})
