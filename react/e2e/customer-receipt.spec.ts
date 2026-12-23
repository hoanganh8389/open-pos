import { expect, test } from '@playwright/test'
import { SKU, openSale, payCash, scan } from './helpers'

test.describe('khách hàng', () => {
  test('khách mới theo SĐT: tạo khi chốt đơn, tìm lại thấy kèm số đơn; mỗi tab một khách', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.kun)
    await page.keyboard.press('F4')
    const customer = page.getByRole('combobox', { name: 'Tìm khách' })
    await customer.fill('0911 222 333')
    await page.getByRole('button', { name: '+ Tạo khách' }).click()
    await page.getByPlaceholder('Tên khách').fill('Khách Thử E2E')
    await page.getByRole('button', { name: 'Dùng khách mới' }).click()
    // 33f2b957 (main): ô khách đã chọn chỉ hiện SĐT, rê chuột (title) xem tên.
    await expect(customer).toHaveValue('0911222333')
    await expect(customer).toHaveAttribute('title', /Khách Thử E2E/)
    const result = await payCash(page)
    await expect(result).toContainText('Khách Thử E2E · 0911222333')
    await result.getByRole('button', { name: /Bán đơn mới/ }).click()

    await page.keyboard.press('F4')
    await customer.fill('0911222333')
    const found = page.getByRole('listbox').getByRole('option')
    await expect(found).toHaveCount(1)
    // Dòng khách như màn cũ: tên + số đơn, dưới là SĐT
    await expect(found).toContainText('Khách Thử E2E')
    await expect(found).toContainText('1 đơn')
    await expect(found).toContainText('0911222333')
    await customer.press('Enter')
    await page.getByRole('button', { name: 'Thêm hoá đơn' }).click()
    await expect(customer).toBeVisible() // tab mới: khách lẻ
    await page.getByRole('tab', { name: /Hóa đơn 1/ }).click()
    await expect(customer).toHaveValue('0911222333')
    await expect(customer).toHaveAttribute('title', /Khách Thử E2E/)
  })
})

test.describe('bill', () => {
  test('xem trước đúng số liệu; bấm P in khổ 80mm, cùng nội dung', async ({ page }) => {
    // Không có máy in khi chạy ngầm: giữ lại HTML trang in thay vì mở hộp in.
    await page.addInitScript(() => {
      const w = window as unknown as { __printed: string[] }
      w.__printed = []
      const desc = Object.getOwnPropertyDescriptor(HTMLIFrameElement.prototype, 'contentWindow')!
      Object.defineProperty(HTMLIFrameElement.prototype, 'contentWindow', {
        get() {
          const fw = desc.get!.call(this) as (Window & { __patched?: boolean }) | null
          if (fw && !fw.__patched) {
            fw.__patched = true
            fw.print = () => {
              w.__printed.push(fw.document.documentElement.outerHTML)
              fw.dispatchEvent(new Event('afterprint'))
            }
          }
          return fw
        },
      })
    })
    await openSale(page)
    await scan(page, SKU.biomil400)
    await scan(page, SKU.biomil400)
    // NT-BH-022: không giảm tay — 2 × 325.000.
    await payCash(page, '700.000')
    const preview = page.getByTestId('receipt-preview')
    await expect(preview).toContainText('BẢN THỬ')
    await expect(preview).toContainText('Biomil Plus 1 400g')
    await expect(preview).toContainText('TỔNG THANH TOÁN650.000')
    await expect(preview).toContainText('Tiền trả lại khách50.000')
    await page.keyboard.press('p')
    await expect.poll(() => page.evaluate(() => (window as unknown as { __printed: string[] }).__printed.length)).toBe(1)
    const printed = await page.evaluate(() => (window as unknown as { __printed: string[] }).__printed[0]!)
    expect(printed).toContain('size: 80mm')
    expect(printed).toContain('PHIẾU BÁN HÀNG')
    expect(printed).toContain('650.000')
  })
})

test.describe('danh mục lưu trên máy', () => {
  test('đã mở một lần: mất mạng vẫn tìm được hàng', async ({ page }) => {
    await openSale(page)
    await page.waitForTimeout(500)
    await openSale(page, '?scenario=offline')
    await page.getByRole('combobox', { name: 'Tìm sản phẩm' }).fill('biomil plus')
    await expect(page.getByRole('listbox').getByRole('option').first()).toContainText('Biomil Plus')
  })

  test('máy mới tinh mà mất mạng: báo rõ chưa có danh mục', async ({ page }) => {
    await page.goto('./?scenario=offline')
    await expect(page.getByText('máy chưa có danh mục, cần có mạng ở lần mở đầu tiên')).toBeVisible({ timeout: 20_000 })
  })
})
