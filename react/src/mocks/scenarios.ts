// Kịch bản lỗi của fake API (docs 13 §2). Bật bằng ?scenario=a,b trên URL,
// hoặc setScenarios() trong test.

export const SCENARIOS = [
  'out_of_stock',
  'price_changed',
  'session_expired',
  'network_flaky',
  'lost_response',
  'in_progress',
  'source_a_down',
  'offline',
  'no_manual_promo',
  'slow',
  /** Plugin hoá đơn: lần phát hành đầu lỗi ở bước gửi CQT (thử nút Gửi lại). */
  'einvoice_fail',
  /** API kế toán (module pos) chết, WP vẫn sống: máy bán sang chế độ dự phòng (docs 16). */
  'pg_down',
  /** Kế toán NT-BH-025: mọi chương trình khuyến mại máy hỏi đều đã hết lượt ở cửa hàng (báo trước khi thanh toán). */
  'promo_quota_exhausted',
  /** Kế toán NT-BH-026: mọi đơn có khách được phát voucher lần mua sau (bill in mã). */
  'voucher_next_purchase',
  /** G1: kế toán (bị chiếm quyền / lỗi) gửi danh mục bản mới có thuế 37 % và giá âm — máy bán phải giữ bản lưu tốt và báo. */
  'corrupt_catalog',
  /** G1: kế toán ghi đơn nhưng trả về đơn bị sửa tổng tiền — máy bán không được báo thành công (chưa rõ, đối chiếu). */
  'corrupt_order',
] as const

export type Scenario = (typeof SCENARIOS)[number]

let active = new Set<Scenario>()
let latencyOverride: number | null = null

export function initScenariosFromUrl(search: string): void {
  const params = new URLSearchParams(search)
  const names = (params.get('scenario') ?? '').split(',').map((s) => s.trim())
  active = new Set(SCENARIOS.filter((s) => names.includes(s)))
  const latency = params.get('mockLatency')
  latencyOverride = latency !== null && /^\d+$/.test(latency) ? Number(latency) : null
}

export function setScenarios(names: Scenario[]): void {
  active = new Set(names)
}

export function isActive(name: Scenario): boolean {
  return active.has(name)
}

export function activeScenarios(): Scenario[] {
  return [...active]
}

/** Độ trễ giả: mặc định 150-400ms, `slow` = 2 giây, `?mockLatency=` ghi đè. */
export function latencyMs(): number {
  if (latencyOverride !== null) return latencyOverride
  if (isActive('slow')) return 2000
  return 150 + Math.floor(Math.random() * 250)
}

export function setLatency(ms: number | null): void {
  latencyOverride = ms
}
