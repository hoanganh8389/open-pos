// [2026-12-23] Nạp qua Vite SSR trong e2e-hybrid: handler của fake API chạy PHÍA MÁY CHỦ GIẢ (thay "kế toán thật" + "WP thật").
// Trình duyệt chạy bản hybrid trong dist (không MSW) và gọi máy chủ này qua HTTP như gọi API thật.
export { getResponse } from 'msw'
export { handlers } from '@/mocks/handlers'
export { resetDb, BRANCH } from '@/mocks/db'
