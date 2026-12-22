import { expect, test, type Page } from '@playwright/test'
import { openSale } from './helpers'

// POS-26: ba khổ màn (điện thoại 390×844, máy tính bảng 768×1024, quầy 1366×768) cho màn bán và mọi route ngoài màn bán:
// không tràn ngang cả trang (bảng rộng, thanh menu cuộn trong khung của nó), mọi nút / ô đang hiện bấm tới được.

const VIEWPORTS = [
  { name: 'phone', width: 390, height: 844 },
  { name: 'tablet', width: 768, height: 1024 },
  { name: 'counter', width: 1366, height: 768 },
]

const ROUTES = [
  'orders', 'returns', 'customers', 'customer-lookup', 'overview', 'shift', 'sales-report', 'sales-summary', 'sales-collection',
  'category-sales', 'daily-sales', 'selling-policies', 'cskh-log', 'activity-log', 'settings', 'shop-theme', 'training', 'payments',
  'einvoice-status', 'qr-config', 'internal-transfers', 'transfer-log', 'transfer-requests', 'internal-transfer-report', 'cash-fund',
  'money-transfer', 'money-transfer-create', 'stock-report', 'stock-ledger', 'stock-card', 'adjustment-export', 'stock-max-existing',
  'stock-max-new', 'shelf-layout', 'transfer-request-form', 'expiring-products',
]

async function layout(page: Page) {
  return page.evaluate(() => {
    const vw = document.documentElement.clientWidth
    const overflow = document.documentElement.scrollWidth - vw
    // Mọi nút / ô / liên kết đang hiện phải bấm tới được: nằm trong khổ màn, hoặc nằm trong một khung cuộn ngang của riêng nó
    // (thanh menu, bảng rộng) — cuộn khung đó (chuột, vuốt, Tab) là tới. Phần tử ra ngoài khổ mà không có khung cuộn = mất nút.
    const scrollable = (el: HTMLElement) => {
      for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
        if (/auto|scroll/.test(getComputedStyle(p).overflowX)) return true
      }
      return false
    }
    const unreachable = [...document.querySelectorAll<HTMLElement>('h1, button, input, select, textarea, a[href]')]
      .filter((el) => el.offsetParent !== null)
      .filter((el) => {
        const r = el.getBoundingClientRect()
        return r.width > 0 && (r.left < -1 || r.right > vw + 1) && !scrollable(el)
      })
      .map((el) => (el.getAttribute('aria-label') || el.textContent || el.tagName).trim().slice(0, 40))
    return { vw, overflow, unreachable }
  })
}

for (const vp of VIEWPORTS) {
  test.describe(`khổ ${vp.name} ${vp.width}×${vp.height}`, () => {
    test.use({ viewport: { width: vp.width, height: vp.height } })

    test('màn bán: không tràn ngang, mọi nút bấm tới được, ô tìm hàng trong khổ', async ({ page }) => {
      await openSale(page)
      const l = await layout(page)
      expect(l.overflow, `tràn ngang ${l.overflow}px`).toBeLessThanOrEqual(1)
      expect(l.unreachable, `màn bán: phần tử ra ngoài khổ ở ${vp.width}px`).toEqual([])
      const search = await page.getByRole('combobox', { name: 'Tìm sản phẩm' }).boundingBox()
      expect(search!.x).toBeGreaterThanOrEqual(0)
      expect(search!.x + search!.width).toBeLessThanOrEqual(l.vw + 1)
    })

    for (const route of ROUTES) {
      test(`/${route}: không tràn ngang, mọi nút bấm tới được`, async ({ page }) => {
        await page.goto(`./${route}`)
        await expect(page.locator('h1').first()).toBeVisible({ timeout: 30_000 })
        // Chờ dữ liệu giả về (hết khung "Đang tải").
        await expect(page.getByRole('status').filter({ hasText: /Đang tải/ })).toHaveCount(0, { timeout: 15_000 })
        const l = await layout(page)
        expect.soft(l.overflow, `/${route} tràn ngang ${l.overflow}px ở ${vp.width}px`).toBeLessThanOrEqual(1)
        expect.soft(l.unreachable, `/${route} phần tử ra ngoài khổ ở ${vp.width}px`).toEqual([])
      })
    }
  })
}
