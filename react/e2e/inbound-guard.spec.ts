import { expect, test } from '@playwright/test'
import { SKU, openSale, payable, payCash, rows, scan, setScenarios } from './helpers'

// [2026-12-23] G1 ranh giới tin cậy (KE-HOACH-DOC-LAP-KE-TOAN T2, phần máy bán): kế toán gửi dữ liệu sai thì máy bán không dùng.

test.describe('G1: kế toán gửi dữ liệu sai', () => {
  test('danh mục bản mới hỏng (thuế 37 %, giá âm): giữ danh mục đã lưu, báo rõ, vẫn bán đúng giá cũ', async ({ page }) => {
    const warnings: string[] = []
    page.on('console', (m) => { if (m.type() === 'warning' && m.text().includes('[POS-API]')) warnings.push(m.text()) })
    await openSale(page) // lần đầu: danh mục tốt fake-1 lưu vào IndexedDB
    await openSale(page, '?scenario=corrupt_catalog') // bootstrap báo fake-2-corrupt → máy tải lại, kế toán trả bản hỏng
    await expect(page.getByTestId('connection-warning')).toContainText('Danh mục kế toán gửi về không hợp lệ')
    await scan(page, SKU.biomil800)
    await expect(rows(page)).toHaveCount(1)
    await expect(payable(page)).toContainText('650.000')
    // Bản lưu trên máy vẫn là bản tốt (không bị ghi đè bằng bản hỏng).
    const stored = await page.evaluate(() => new Promise<string[]>((resolve, reject) => {
      const req = indexedDB.open('tgs-pos')
      req.onerror = () => reject(req.error)
      req.onsuccess = () => {
        const all = req.result.transaction('kv').objectStore('kv').getAll()
        all.onsuccess = () => resolve((all.result as { key: string; value: { version?: string } }[])
          .filter((r) => r.key.startsWith('catalog.snapshot')).map((r) => r.value.version ?? ''))
        all.onerror = () => reject(all.error)
      }
    }))
    expect(stored).toEqual(['fake-1'])
    expect(warnings.join('\n')).toContain('pos.catalog.snapshot')
  })

  test('đơn trả về bị sửa tổng tiền: không báo thành công, khoá giỏ ở trạng thái "chưa rõ" để đối chiếu', async ({ page }) => {
    const posts: string[] = []
    page.on('request', (req) => {
      if (req.method() === 'POST' && new URL(req.url()).pathname.endsWith('/pos/orders')) posts.push(req.headers()['idempotency-key'] ?? '')
    })
    await openSale(page)
    await scan(page, SKU.kun)
    await setScenarios(page, ['corrupt_order'])
    await payCash(page)
    const alert = page.getByRole('alert').filter({ hasText: 'Chưa rõ đơn đã tạo' })
    await expect(alert).toBeVisible({ timeout: 20_000 })
    await expect(alert).toContainText('Dữ liệu kế toán gửi về bất thường')
    await expect(page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })).toBeHidden()
    await expect(page.getByLabel(`Số lượng ${SKU.kun}`)).toBeDisabled()
    expect(posts).toHaveLength(1) // không tự gửi lại
    // Kế toán trả lại đúng đơn (hết sửa): Gửi lại cùng key → nhận đơn, không tạo trùng.
    await setScenarios(page, [])
    await alert.getByRole('button', { name: 'Gửi lại' }).click()
    await expect(page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })).toBeVisible()
    expect(new Set(posts).size).toBe(1)
  })
})
