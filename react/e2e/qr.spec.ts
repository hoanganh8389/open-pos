import { expect, test, type Page } from '@playwright/test'
import { SKU, openSale, scan } from './helpers'

// QR chuyển khoản (C2; docs 10 Q2 = B, QRa–c). Ngân hàng giả: POST .../tgs-pos/v1/qr/__bank của cổng WP giả.

async function bankCredit(page: Page, description: string, amount: number) {
  await page.evaluate(
    async ([d, a]) => {
      await fetch(new URL('/wp-json/tgs-pos/v1/qr/__bank', location.origin), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ description: d, amount: a }),
      })
    },
    [description, amount] as const,
  )
}

const qrDialog = (page: Page) => page.getByRole('dialog').filter({ hasText: 'Chuyển khoản đơn' })

async function sellByQr(page: Page) {
  await openSale(page)
  await scan(page, SKU.biomil400) // 325.000
  await page.keyboard.press('F7')
  const dialog = qrDialog(page)
  await expect(dialog).toBeVisible()
  await expect(dialog.getByTestId('qr-amount')).toHaveText('325.000đ')
  const content = (await dialog.getByTestId('qr-content').textContent())!
  expect(content).toMatch(/^TT QR \S+ TGSSHOP1$/)
  return { dialog, content }
}

test.describe('QR chuyển khoản', () => {
  test('F7: hiện mã, đếm ngược; tiền về đúng mã + đúng tiền thì đơn tự chốt', async ({ page }) => {
    const { dialog, content } = await sellByQr(page)
    await expect(dialog.getByTestId('qr-status')).toContainText('Đang chờ tiền về… còn 4:')
    await bankCredit(page, `CT ${content} 123456`, 325000)
    const result = page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })
    await expect(result).toBeVisible({ timeout: 10_000 })
    await expect(dialog).toBeHidden()
  })

  test('sai số tiền: báo lệch, không chốt; thu ngân bấm "Đã thanh toán" có ghi chú thì chốt', async ({ page }) => {
    const { dialog, content } = await sellByQr(page)
    await bankCredit(page, content, 300000)
    await expect(dialog.getByTestId('qr-status')).toContainText('sai số tiền', { timeout: 10_000 })
    await dialog.getByRole('button', { name: 'Đã thanh toán' }).click()
    await dialog.getByRole('textbox', { name: 'Ghi chú xác nhận' }).fill('khách chuyển bù 25k')
    await dialog.getByRole('button', { name: 'Xác nhận đã nhận tiền' }).click()
    await expect(page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })).toBeVisible()
  })

  test('đóng hộp: đơn vẫn chờ, mở lại ở màn Đơn hàng rồi tạo mã mới', async ({ page }) => {
    const { dialog } = await sellByQr(page)
    const code = (await dialog.getByRole('heading').textContent())!.replace(/.*Chuyển khoản đơn /, '').trim()
    await dialog.getByRole('button', { name: 'Đóng' }).click()
    await expect(page.getByText(`Đơn ${code} vẫn chờ chuyển khoản`)).toBeVisible()

    await page.getByRole('navigation').getByRole('link', { name: 'Đơn hàng' }).click() // không tải lại trang: fake giữ dữ liệu trong bộ nhớ
    await page.getByRole('row').filter({ hasText: code }).click()
    const detail = page.getByRole('dialog').filter({ hasText: code })
    await detail.getByRole('button', { name: 'Mở QR' }).click()
    const reopened = qrDialog(page)
    await expect(reopened.getByTestId('qr-amount')).toHaveText('325.000đ')
    await reopened.getByRole('button', { name: 'Tạo mã mới' }).click()
    await expect(reopened.getByTestId('qr-status')).toContainText('Đang chờ tiền về')
    await reopened.getByRole('button', { name: 'Huỷ đơn' }).click()
    await page.getByRole('alertdialog').getByRole('button', { name: 'Huỷ đơn' }).click()
    await expect(reopened).toBeHidden()
  })

  test('chia tiền có phần QR: tiền mặt thu ngay, hộp QR cho phần còn lại', async ({ page }) => {
    await openSale(page)
    await scan(page, SKU.biomil400)
    await page.keyboard.press('F8')
    const split = page.getByRole('dialog', { name: 'Thanh toán nhiều hình thức' })
    await split.getByRole('textbox', { name: 'Số tiền Tiền mặt' }).fill('100000')
    await expect(split.getByRole('textbox', { name: 'Số tiền QR VTB CT' })).toHaveValue('225.000')
    await split.getByRole('button', { name: 'Xác nhận (Enter)' }).click()
    const dialog = qrDialog(page)
    await expect(dialog).toContainText('Phần QR 225.000đ / tổng đơn 325.000đ')
    await expect(dialog.getByTestId('qr-amount')).toHaveText('225.000đ')
  })
})
