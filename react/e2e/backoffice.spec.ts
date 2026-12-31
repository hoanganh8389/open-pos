import { expect, test, type Page } from '@playwright/test'
import { SKU, giftRows, openPromo, openSale, payCash, scan } from './helpers'

// Màn sau bán trên fake API: Đơn hàng (chi tiết, CTKM từng dòng, bill Z, hoàn hàng), Lịch sử hoàn, Tổng quan,
// Khách hàng, Tra cứu khách, Chốt ca / mở ca. Fake giữ dữ liệu trong bộ nhớ trang: đi giữa các màn bằng menu,
// không tải lại trang.

const nav = (page: Page, name: string) => page.getByRole('navigation', { name: 'Menu POS' }).getByRole('link', { name, exact: true }).click()

async function sellBiomilWithGift(page: Page) {
  await openSale(page)
  await scan(page, SKU.biomil400)
  const qty = page.getByRole('textbox', { name: `Số lượng ${SKU.biomil400}` })
  await qty.fill('2')
  await qty.press('Enter')
  await openPromo(page)
  await page.getByRole('region', { name: 'Khuyến mãi' }).getByRole('checkbox', { name: /Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng/ }).check()
  await expect(giftRows(page)).toContainText('100045001Z')
  const result = await payCash(page)
  const code = (await result.getByRole('heading').textContent())!.match(/\d{5}BT\d+/)![0]
  await result.getByRole('button', { name: /Bán đơn mới/ }).click()
  return code
}

test.describe('màn sau bán', () => {
  test('đơn có quà: danh sách đơn → chi tiết có bill Z → hoàn 1 lon → lịch sử hoàn, tổng quan trừ tiền hoàn', async ({ page }) => {
    const code = await sellBiomilWithGift(page)
    await nav(page, 'Đơn hàng')
    const sort = page.getByRole('button', { name: 'Tổng tiền', exact: true })
    await sort.press('Enter')
    await expect(page.getByRole('columnheader', { name: 'Tổng tiền' })).toHaveAttribute('aria-sort', 'ascending')
    await page.getByLabel('Lọc mã đơn').fill(code)
    await page.getByRole('row').filter({ hasText: code }).click()
    const detail = page.getByRole('dialog', { name: `Đơn ${code}` })
    await expect(detail.getByRole('region', { name: 'Bill Z' })).toContainText(`${code}Z`)
    await expect(detail.getByRole('region', { name: 'Bill Z' })).toContainText('100045001Z')

    await detail.getByRole('button', { name: 'Hoàn hàng' }).click()
    const ret = page.getByRole('dialog', { name: `Hoàn hàng đơn ${code}` })
    await expect(ret.getByRole('note')).toContainText('G1')
    const qty = ret.getByRole('textbox', { name: `Hoàn ${SKU.biomil400}` })
    await qty.fill('1')
    await qty.press('Enter')
    await expect(ret).toContainText('Trả khách: 325.000đ')
    await ret.getByRole('textbox', { name: 'Lý do hoàn' }).fill('Móp hộp')
    await ret.getByRole('button', { name: 'Xác nhận hoàn' }).click()
    await expect(page.getByText(/Đã hoàn \d{5}\.B\d+: trả khách 325\.000đ/)).toBeVisible()
    // Hoàn xong quay lại chi tiết đơn, thấy ngay số đã hoàn
    await expect(detail).toContainText('Đã hoàn−325.000')
    await detail.getByRole('button', { name: 'Đóng' }).first().click()

    await nav(page, 'Hoàn hàng')
    const returnTable = page.getByRole('table').filter({ has: page.getByRole('columnheader', { name: 'Mã hoàn', exact: true }) })
    await returnTable.getByRole('button', { name: 'Tổng tiền', exact: true }).press('Enter')
    await expect(returnTable.getByRole('columnheader', { name: 'Tổng tiền' })).toHaveAttribute('aria-sort', 'ascending')

    const row = page.getByRole('row').filter({ hasText: code })
    await expect(row).toContainText('Móp hộp')
    await expect(row).toContainText('Chờ KT xem KM')

    await nav(page, 'Tổng quan')
    await expect(page.getByText('Tiền thực nhận').locator('..')).toContainText('325.000')
    await expect(page.getByRole('region', { name: 'Chương trình khuyến mãi' })).toContainText('BIOMILQUA')
  })

  test('chốt ca: két thiếu thì báo, chốt xong màn bán báo chưa mở ca; mở ca mới bán tiếp được', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.kun)
    await (await payCash(page, '50.000')).getByRole('button', { name: /Bán đơn mới/ }).click()

    const submits: string[] = []
    page.on('request', request => {
      const path = new URL(request.url()).pathname
      if (request.method() === 'POST' && /\/shifts\/(open|close)$/.test(path)) submits.push(path.split('/').at(-1)!)
    })

    await nav(page, 'Chốt ca')
    await expect(page.getByText('Két phải có').locator('..')).toContainText('14.000')
    // [2026-12-23 Võ Hoàng] Chốt 23/12 mục 6: đếm két theo mệnh giá (13.000 = 1×10.000 + 1×2.000 + 1×1.000).
    for (const d of ['10.000', '2.000', '1.000']) {
      const cell = page.getByRole('textbox', { name: `Số tờ ${d}` })
      await cell.fill('1')
      await cell.press('Enter')
    }
    await expect(page.getByText('Thiếu 1.000')).toBeVisible()
    await page.getByRole('button', { name: 'Chốt ca', exact: true }).evaluate(button => {
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    })
    await expect(page.getByRole('status').filter({ hasText: 'Đã chốt ca' })).toContainText('Két thiếu 1.000')

    await nav(page, 'Bán hàng')
    await expect(page.getByRole('link', { name: /Chưa mở ca/ })).toBeVisible()
    // Mở ca bằng hộp thoại ngay trên màn bán.
    await page.getByRole('link', { name: /Chưa mở ca/ }).click()
    const dialog = page.getByRole('dialog')
    const cash = dialog.getByRole('textbox', { name: 'Tiền đầu ca' })
    await cash.fill('500000')
    await cash.press('Enter')
    await dialog.getByRole('button', { name: 'Mở ca', exact: true }).evaluate(button => {
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    })
    await expect(dialog).toBeHidden()
    expect(submits).toEqual(['close', 'open'])

    await scan(page, SKU.kun)
    await expect(await payCash(page)).toContainText('Đã chốt đơn')
  })

  test('khách hàng: tìm theo tên, xem đơn; tra cứu đúng SĐT', async ({ page }) => {
    await openSale(page)
    await nav(page, 'Tra cứu khách')
    await page.getByRole('searchbox', { name: 'SĐT hoặc tên khách' }).fill('0000000000')
    await page.getByRole('button', { name: 'Tra cứu' }).click()
    await expect(page.getByText('Không có khách nào dùng SĐT 0000000000.')).toBeVisible()

    await nav(page, 'Khách hàng')
    const customerTable = page.getByRole('table').filter({ has: page.getByRole('columnheader', { name: 'Mua gần nhất' }) })
    await customerTable.getByRole('button', { name: 'Mua gần nhất' }).press('Enter')
    await expect(customerTable.getByRole('columnheader', { name: 'Mua gần nhất' })).toHaveAttribute('aria-sort', 'ascending')

    const first = page.getByRole('row').filter({ has: page.getByRole('cell') }).first()
    const phone = (await first.getByRole('cell').nth(1).textContent())!.trim()
    await first.click()
    await expect(page.getByRole('region', { name: /^Khách / })).toContainText(phone)

    await nav(page, 'Tra cứu khách')
    await page.getByRole('searchbox', { name: 'SĐT hoặc tên khách' }).fill(phone)
    await page.getByRole('button', { name: 'Tra cứu' }).click()
    await expect(page.getByRole('region', { name: /^Khách / })).toContainText(phone)
  })
})
