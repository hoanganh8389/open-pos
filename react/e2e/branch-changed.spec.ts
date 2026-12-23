import { expect, test, type Page } from '@playwright/test'
import { SKU, openSale, payCash, scan, setScenarios } from './helpers'

// REGRESSIONS.md BRANCH_CHANGED (P0) — GATE-1-F1 trên màn bán (API giả). Hai cửa hàng của một mạng WordPress chung origin nên
// chung IndexedDB: đơn đang "chưa rõ kết quả" của cửa hàng A vẫn hiện khi mở máy bán của cửa hàng B. Gửi lại ở B phải bị chặn
// (không có POST nào sang chi nhánh mới); quay về A thì gửi lại đúng khoá cũ. Chỉ thêm test, không đổi logic bán (I-0).

const OTHER = 'OTHER-SHOP'

/** Vé SSO giả mang chi nhánh (API giả đọc `branch_code` trong phần đầu vé, không kiểm chữ ký). */
function ticketFor(branch: string) {
  return Buffer.from(JSON.stringify({ branch_code: branch, branch_name: branch })).toString('base64url') + '.e2e'
}

/** Trang vỏ WP của cửa hàng `branch`: đặt trước lần mở trang kế tiếp (đọc ở addInitScript). */
async function useShop(page: Page, branch: string | null) {
  await page.evaluate(([b, t]) => {
    if (b) localStorage.setItem('e2e-shop', JSON.stringify({ branch: b, ticket: t }))
    else localStorage.removeItem('e2e-shop')
  }, [branch, branch ? ticketFor(branch) : null] as const)
}

test('đổi chi nhánh khi đơn chưa rõ kết quả: Gửi lại bị chặn ở chi nhánh khác, về chi nhánh gốc gửi lại đúng khoá', async ({ page }) => {
  await page.addInitScript(() => {
    const raw = localStorage.getItem('e2e-shop')
    if (!raw) return
    const shop = JSON.parse(raw) as { branch: string; ticket: string }
    ;(window as unknown as { __POS_BOOT__: unknown }).__POS_BOOT__ = { basename: '/pos', branchCode: shop.branch, ticket: shop.ticket }
  })
  const posts: { key: string; branch: string; bodyBranch: string | undefined }[] = []
  page.on('request', (req) => {
    if (req.method() !== 'POST' || !new URL(req.url()).pathname.endsWith('/pos/orders')) return
    const body = req.postDataJSON() as { branchCode?: string } | null
    posts.push({ key: req.headers()['idempotency-key'] ?? '', branch: req.headers()['x-branch'] ?? '', bodyBranch: body?.branchCode })
  })

  // Cửa hàng gốc: rớt mạng lúc chốt đơn → đơn chưa rõ kết quả, tab khoá.
  await openSale(page)
  await scan(page, SKU.kun)
  await setScenarios(page, ['offline'])
  await payCash(page)
  const pending = page.getByRole('alert').filter({ hasText: 'Chưa rõ đơn đã tạo' })
  await expect(pending).toBeVisible({ timeout: 20_000 })
  expect(posts.length).toBeGreaterThan(0)
  const key = posts[0]!.key
  const origin = posts[0]!.branch
  expect(key).not.toBe('')
  expect(origin).not.toBe(OTHER)
  expect(posts.every((p) => p.key === key && p.branch === origin && p.bodyBranch === origin)).toBe(true)
  const sentAtOrigin = posts.length

  // Mở máy bán của cửa hàng khác (cùng trình duyệt): đơn treo vẫn hiện, Gửi lại không được gửi đi.
  await useShop(page, OTHER)
  await openSale(page)
  await expect(pending).toBeVisible()
  await expect(page.getByLabel(`Số lượng ${SKU.kun}`)).toBeDisabled()
  await pending.getByRole('button', { name: 'Gửi lại' }).click()
  await expect(page.getByText('Đơn đang chờ thuộc chi nhánh khác. Hãy mở đúng chi nhánh để gửi lại.')).toBeVisible()
  await pending.getByRole('button', { name: 'Bán dự phòng' }).click()
  await expect(page.getByText('Cần đối soát chi nhánh của đơn đang chờ trước khi chuyển sang bán dự phòng.')).toBeVisible()
  await expect(pending).toBeVisible()
  expect(posts).toHaveLength(sentAtOrigin)
  expect(posts.some((p) => p.branch === OTHER)).toBe(false)

  // Về lại cửa hàng gốc: Gửi lại dùng đúng khoá cũ, chốt được một đơn.
  await useShop(page, null)
  await openSale(page)
  await expect(pending).toBeVisible()
  await pending.getByRole('button', { name: 'Gửi lại' }).click()
  await expect(page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })).toBeVisible()
  expect(posts.length).toBe(sentAtOrigin + 1)
  expect(posts.at(-1)).toEqual({ key, branch: origin, bodyBranch: origin })
})
