import { expect, test } from '@playwright/test'
import { SKU, openSale, payCash, rows, scan, setScenarios } from './helpers'

test.describe('chốt đơn tiền mặt', () => {
  test('bán thường: số phiếu từ dải đã giữ, tiền thối, giỏ trống, số phiếu kế tiếp', async ({ page }) => {
    await openSale(page)
    await expect(page.getByTestId('invoice-code')).toHaveValue('26001BT10000')
    await scan(page, SKU.biomil800)
    const result = await payCash(page, '700.000')
    await expect(result).toContainText('Đã chốt đơn 26001BT10000')
    await expect(result).toContainText('Tiền thối50.000')
    await result.getByRole('button', { name: /Bán đơn mới/ }).click()
    await expect(rows(page)).toHaveCount(0)
    await expect(page.getByTestId('invoice-code')).toHaveValue('26001BT10001')
  })

  test('hai sự kiện xác nhận liên tiếp chỉ gửi một đơn', async ({ page }) => {
    const orderRequests: string[] = []
    page.on('request', req => {
      if (req.method() === 'POST' && new URL(req.url()).pathname.endsWith('/pos/orders')) {
        orderRequests.push(req.headers()['idempotency-key'] ?? '')
      }
    })
    await openSale(page)
    await scan(page, SKU.kun)
    await page.keyboard.press('F7')
    const dialog = page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })
    await dialog.getByRole('button', { name: '50.000', exact: true }).click()
    await dialog.getByRole('button', { name: 'Xác nhận (Enter)' }).evaluate(button => {
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
      button.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    })
    await expect(page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })).toBeVisible()
    expect(orderRequests).toHaveLength(1)
    expect(orderRequests[0]).not.toBe('')
  })

  test('quét rồi bấm F7 ngay: không báo nhầm "Giỏ hàng trống" (lỗi chập chờn 30/10)', async ({ page }) => {
    await openSale(page)
    for (let i = 0; i < 5; i++) {
      await scan(page, SKU.kun)
      await page.keyboard.press('F7')
      await expect(page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })).toBeVisible()
      await page.keyboard.press('Escape')
    }
  })

  test('hết tồn ngay từ đầu: cổng kiểm giỏ chặn trước khi gửi đơn', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await setScenarios(page, ['out_of_stock']) // máy khác bán hết ngay sau khi quét (quét lúc đã biết hết thì chặn luôn)
    await page.keyboard.press('F7')
    await expect(page.getByRole('dialog', { name: 'Có hàng không bán được' })).toContainText('Hết hàng')
    await expect(page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })).toBeHidden()
  })

  test('hết tồn giữa lúc kiểm và lúc gửi: server báo rõ mã còn bao nhiêu, giỏ mở khoá để sửa', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.keyboard.press('F7')
    const cash = page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })
    await expect(cash).toBeVisible()
    await setScenarios(page, ['out_of_stock']) // máy khác vừa bán hết
    await cash.getByRole('button', { name: 'Xác nhận (Enter)' }).click()
    await expect(page.getByText(/Không đủ tồn.*Biomil Plus 1 400g còn 0/)).toBeVisible()
    await expect(page.getByLabel(`Số lượng ${SKU.biomil400}`)).toBeEnabled()
  })

  test('đang bán thì rớt mạng: khoá giỏ, tải lại vẫn khoá, Gửi lại thì chốt được', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.kun)
    await setScenarios(page, ['offline'])
    await payCash(page)
    const alert = page.getByRole('alert').filter({ hasText: 'Chưa rõ đơn đã tạo' })
    await expect(alert).toBeVisible({ timeout: 20_000 })
    await expect(page.getByLabel(`Số lượng ${SKU.kun}`)).toBeDisabled()
    await openSale(page)
    await expect(alert).toBeVisible()
    await alert.getByRole('button', { name: 'Gửi lại' }).click()
    await expect(page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })).toBeVisible()
  })

  test('mất phản hồi lần đầu: tự gửi lại cùng key, nhận đúng đơn cũ, không tạo trùng', async ({ page }) => {
    await openSale(page, '?scenario=lost_response')
    await scan(page, SKU.biomil800)
    const result = await payCash(page)
    await expect(result).toContainText('Đơn đã được tạo ở lần gửi trước')
    await expect(result).toContainText('Gửi 2 lần do mạng chập chờn — không tạo trùng')
  })

  test('mở trang khi đã mất mạng: ứng dụng vẫn hiện, giỏ đã lưu còn nguyên', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    // Chờ IndexedDB ghi xong thay vì đoán thời gian debounce khi chạy song song.
    await expect.poll(() => page.evaluate(() => new Promise<number>((resolve, reject) => {
      const request = indexedDB.open('tgs-pos')
      request.onerror = () => reject(request.error)
      request.onsuccess = () => {
        const db = request.result
        const tabs = db.transaction('cartTabs').objectStore('cartTabs').getAll()
        tabs.onerror = () => reject(tabs.error)
        tabs.onsuccess = () => resolve(tabs.result[0]?.lines.length ?? 0)
        db.close()
      }
    }))).toBe(1)
    await openSale(page, '?scenario=offline')
    await expect(rows(page)).toHaveCount(1)
    await expect(rows(page)).toContainText(SKU.biomil400)
    await expect(page.getByText('Đang bán chế độ dự phòng')).toBeVisible()
    await scan(page, SKU.kun)
    await expect(rows(page)).toHaveCount(2)
  })
})
