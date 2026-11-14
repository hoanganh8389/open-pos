export const API_MODE = import.meta.env.VITE_API_MODE ?? 'mock'

export const REAL_GROUPS = (import.meta.env.VITE_API_REAL ?? '')
  .split(',')
  .map((s) => s.trim())
  .filter(Boolean)

/** Có phần nào có thể chạy bằng dữ liệu giả không (bản mock / hybrid). Dải cảnh báo xem phần giả THẬT SỰ đã dùng (fakeUsage). */
export const USES_FAKE_DATA = API_MODE !== 'real'

/**
 * Đơn bán / ca có phải đơn giả không — quyết định in "BẢN THỬ — DỮ LIỆU GIẢ" trên bill. Bản hybrid nối module pos (`posModule`) hoặc
 * nhóm `orders` thật thì đơn, ca là đơn thật của kế toán: KHÔNG in "BẢN THỬ" (trước đây mọi bản không phải `real` đều in, kể cả đơn thật).
 */
export const ORDERS_ARE_FAKE = API_MODE === 'mock' || (API_MODE === 'hybrid' && !REAL_GROUPS.includes('posModule') && !REAL_GROUPS.includes('orders'))
