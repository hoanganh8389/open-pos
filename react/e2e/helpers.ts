import { expect, type Page } from '@playwright/test'

// Thao tác dùng chung cho các bài kiểm màn bán hàng.

/**
 * [2026-12-11 Võ Hoàng] Hộp in giả: không có máy in khi chạy ngầm. Giữ HTML trang in (window.__printed). `print`:
 * - 'fail' (mặc định): print() ném lỗi như máy không gọi được hộp in → màn kết quả Ở LẠI (bài kiểm cũ đọc được màn kết quả);
 * - 'ok': print() chạy bình thường → máy bán tự in rồi đóng màn kết quả, về đơn mới (luồng thật, Ớt Chuông). (đóng góp)
 */
export async function stubPrint(page: Page, mode: 'fail' | 'ok') {
  await page.addInitScript((m) => {
    const w = window as unknown as { __printed?: string[]; __printMode?: string }
    w.__printMode = m
    if (w.__printed) return
    w.__printed = []
    const desc = Object.getOwnPropertyDescriptor(HTMLIFrameElement.prototype, 'contentWindow')!
    Object.defineProperty(HTMLIFrameElement.prototype, 'contentWindow', {
      get() {
        const fw = desc.get!.call(this) as (Window & { __patched?: boolean }) | null
        if (fw && !fw.__patched) {
          fw.__patched = true
          fw.print = () => {
            w.__printed!.push(fw.document.documentElement.outerHTML)
            if (w.__printMode === 'fail') throw new Error('e2e: không có máy in')
            fw.dispatchEvent(new Event('afterprint'))
          }
        }
        return fw
      },
    })
  }, mode)
}

/** Mở màn bán hàng (kèm ?scenario=… nếu cần) và chờ danh mục sẵn sàng. */
export async function openSale(page: Page, query = '', opts: { print?: 'fail' | 'ok' } = {}) {
  await stubPrint(page, opts.print ?? 'fail')
  await page.goto(`./${query}`)
  await expect(page.getByRole('combobox', { name: 'Tìm sản phẩm' })).toBeEnabled({ timeout: 30_000 })
  await expect(page.getByRole('tab').first()).toBeVisible()
  await waitShift(page)
}

/**
 * Chờ thông tin ca bán (bootstrap). Danh mục có thể nạp ngay từ IndexedDB nên ô tìm sẵn sàng trước;
 * bấm F7 lúc này thì màn báo đúng "Chưa tải xong thông tin ca bán" — bài kiểm phải chờ như thu ngân chờ.
 */
export async function waitShift(page: Page) {
  // Kịch bản mất mạng: bootstrap không bao giờ về, màn báo lỗi kết nối thay cho thông tin ca.
  // Màn giống POS cũ: ô "Số phiếu xuất" có số (hoặc "Cấp khi lưu") khi thông tin ca đã về; mất mạng thì có dải báo lỗi kết nối.
  await expect(page.getByTestId('invoice-code').and(page.locator(':not([value="Đang tải…"])')).or(page.getByText(/^Không kết nối được máy chủ/)).first()).toBeVisible({ timeout: 30_000 })
}

/** Như máy quét: gõ mã rồi Enter. */
export async function scan(page: Page, code: string) {
  const search = page.getByRole('combobox', { name: 'Tìm sản phẩm' })
  await search.fill(code)
  await search.press('Enter')
}

/** F7 → (bấm mệnh giá nếu có) → Xác nhận. Trả về hộp kết quả nếu chốt được. */
export async function payCash(page: Page, amountButton?: string) {
  await page.keyboard.press('F7')
  const dialog = page.getByRole('dialog', { name: 'Thanh toán tiền mặt' })
  // Giỏ có khuyến mãi mà chưa mở xem: bấm Thanh toán tự mở hộp chọn khuyến mãi trước (như POS cũ) → tiến hành thanh toán.
  const promoTable = page.getByRole('dialog', { name: 'Chọn quà tặng / giá khuyến mãi' })
  await expect(dialog.or(promoTable)).toBeVisible()
  if (await promoTable.isVisible()) await promoTable.getByRole('button', { name: 'Tiến hành thanh toán' }).click()
  await expect(dialog).toBeVisible()
  if (amountButton) await dialog.getByRole('button', { name: amountButton, exact: true }).click()
  await dialog.getByRole('button', { name: 'Xác nhận (Enter)' }).click()
  return page.getByRole('dialog').filter({ hasText: 'Đã chốt đơn' })
}

/** Mở hộp "Khuyến mãi" (khung khuyến mãi + điểm thành viên) như thu ngân bấm nút ở khung thanh toán; đang mở thì thôi. */
export async function openPromo(page: Page) {
  const dialog = page.getByRole('dialog', { name: 'Khuyến mãi' })
  if (await dialog.isVisible()) return
  await page.locator('aside').getByRole('button', { name: /^Khuyến mãi/ }).click()
  await expect(dialog).toBeVisible()
}

export const rows = (page: Page) => page.locator('main tbody tr')
/** Dòng quà trong giỏ (nhãn TẶNG, giá 0). */
export const giftRows = (page: Page) => page.locator('main tbody tr.pos-line-gift')
export const payable = (page: Page) => page.locator('aside').getByText(/^(Khách phải trả|Tổng thanh toán)/).locator('..')

/** Đổi kịch bản lỗi của fake API khi đang chạy (giả "đang bán thì rớt mạng"). */
export async function setScenarios(page: Page, names: string[]) {
  await page.evaluate((n) => window.__mockApi!.setScenarios(n as never), names)
}

// Mã có trong fixture (src/mocks/fixtures): đủ tồn để bán.
export const SKU = {
  biomil400: '100021001', // 325.000đ, 8%, tồn 93
  biomil800: '100021002', // 650.000đ, 8%, tồn 5
  // ĐVT giả (src/mocks/db.ts withFakeUnits): Hộp ×1, Lốc_4 ×4 (ĐVT bán chính), Thùng_48 ×48
  dielac110: '120052009', // 8.750đ / hộp, Lốc_4 35.000đ, Thùng_48 407.000đ, tồn 71 hộp
  dielacChuoi: '120052022', // 11.000đ / hộp, Lốc_4 44.000đ, Thùng_48 512.000đ, tồn 35 hộp (không đủ 1 thùng)
  dielac180: '120052010', // 13.875đ / hộp, Thùng_48 chưa khai giá
  kun: '160219002', // 14.000đ, 8%, tồn 89
  // Khuyến mãi mẫu (src/mocks/fakePromotions.ts)
  blevit: '100033020', // 122.000đ; từ 2 hộp còn 110.000 (tự áp)
  biomilBarcode: '5412996110352',
}
