import { useSyncExternalStore } from 'react'

// Phần nào của máy bán VỪA được dữ liệu giả trả lời (bản hybrid: đa số đi API thật, vài phần chưa có API thì còn giả).
// MSW báo mỗi yêu cầu khớp handler giả (src/mocks/browser.ts) → ghi tên phần bằng tiếng Việt; dải cảnh báo chỉ hiện khi
// thật sự có phần giả đã dùng, và nói rõ phần nào — không hiện chung chung "chưa nối API" khi bán thật.

/** Tên phần theo đường dẫn (thứ tự: luật cụ thể trước). Không khớp luật nào → chính đường dẫn. */
const RULES: [RegExp, string, string?][] = [
  [/\/pos\/loyalty\//, 'tích điểm, voucher'],
  [/\/pos\/customers\/[^/]+\/loyalty$/, 'tích điểm, voucher'],
  [/\/pos\/customers$/, 'tạo khách mới', 'POST'],
  [/\/move-to-z$/, 'chuyển dòng sang bill Z'],
  [/\/pos\/payments\/qr\/notify$/, 'QR chuyển khoản'],
  [/\/tgs-pos\/v1\/qr-config/, 'cấu hình QR và bill'],
  [/\/tgs-pos\/v1\/payments\//, 'giao dịch thanh toán'],
  [/\/tgs-pos\/v1\/qr/, 'QR chuyển khoản'],
  [/\/pos\/promotions$/, 'khuyến mãi (danh mục cũ)'],
  [/fallback/, 'bán dự phòng'],
  [/einvoice|admin-ajax\.php/, 'hoá đơn điện tử'],
]

export function fakeLabel(method: string, url: string): string {
  const path = (() => {
    try { return new URL(url, 'http://x').pathname } catch { return url }
  })()
  for (const [re, label, only] of RULES) if (re.test(path) && (!only || only === method.toUpperCase())) return label
  return path
}

let used: readonly string[] = []
const listeners = new Set<() => void>()

/** Ghi một yêu cầu vừa do dữ liệu giả trả lời. */
export function markFake(method: string, url: string): void {
  const label = fakeLabel(method, url)
  if (used.includes(label)) return
  used = [...used, label]
  for (const l of listeners) l()
}

/** Các phần đã dùng dữ liệu giả từ lúc mở máy bán (theo thứ tự gặp). */
export function useFakeUsage(): readonly string[] {
  return useSyncExternalStore(
    (cb) => { listeners.add(cb); return () => listeners.delete(cb) },
    () => used,
    () => used,
  )
}

/** Danh sách hiện tại (ngoài React). */
export function fakeUsed(): readonly string[] {
  return used
}

/** Chỉ dùng trong test. */
export function resetFakeUsage(): void {
  used = []
  for (const l of listeners) l()
}
