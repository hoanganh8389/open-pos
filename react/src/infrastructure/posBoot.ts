// Thông tin trang vỏ WP truyền cho SPA (tgs_pos/includes/class-tgs-pos-react-shell.php, docs 04 §3).
// Chạy bằng `npm run dev` / bản demo thì không có, dùng giá trị theo `base` của Vite.

import type { PosHeaderData } from './posHeader'

export type PosBoot = {
  /** Gốc đường dẫn của router, ví dụ /pos. */
  basename: string
  apiBase?: string
  /** Vé SSO HMAC sống 60 giây, đổi lấy phiên ở `POST /pos/auth/exchange`. */
  ticket?: string | null
  branchCode?: string | null
  /** Gốc REST của WP (cổng thanh toán QR…), ví dụ /wp-json/. */
  wpRest?: string
  /** Nonce `wp_rest` cho REST WP gọi bằng cookie đăng nhập. */
  wpNonce?: string
  /** admin-ajax.php của WP (plugin hoá đơn Viettel dùng AJAX của POS cũ). */
  ajaxUrl?: string
  /** Nonce `tgs_pos_nonce` cho các AJAX đó. */
  posNonce?: string
  /** NT-BH-034: nonce `tmd_pos_nonce` (AJAX tra mã số thuế, báo bill Zalo của tgs_pos). */
  tmdNonce?: string
  /** NT-BH-034: blog hiện tại (multisite) — plugin Viettel nhảy đúng site trước khi tra hoá đơn. */
  blogId?: number
  wpUserId?: number
  /** NT-BH-034: shop có plugin hoá đơn Viettel → tự mở màn "Khách xuất hoá đơn" sau khi thanh toán (như POS cũ). */
  einvoice?: boolean
  /**
   * NT-BH-078: trang xem / tải hoá đơn điện tử của website shop (plugin Viettel, vd https://shop/hoa-don/). Có → bill chính in QR
   * `<trang>?d=<mã đơn>`; không có (plugin chưa có trang) → không in QR.
   */
  einvoiceLookupUrl?: string | null
  /** Service worker của fake API, phải nằm dưới `basename` để điều khiển được trang. */
  mockWorker?: string
  /** Khung giống màn POS cũ (15/11/2026): lớp giao diện shop (Mèo Thần Tài…), tên shop / nhân viên. */
  shellClass?: string
  storeName?: string
  cashierName?: string
  /** [2026-11-25 Võ Hoàng] Khối đầu trang (logo, menu chức năng theo quyền / trang của shop, thẻ nhân viên) — React dựng (features/sale/header). */
  header?: PosHeaderData
  /** Ô "Lý do xuất" — danh sách màn cũ (TGS_POS_Export_Reason::options). */
  exportReasons?: { code: string; label: string }[]
  /** Trang cũ của WP mở từ màn bán (Quản lý giao dịch thanh toán…). */
  legacyUrls?: { payments?: string }
  /**
   * NT-BH-027 (18/11/2026): số cuối bộ đếm chế độ 'bt' của shop ở website (TGS_POS_Sale_Code::bt_last_numbers) — mã shop, số phiếu
   * bán cuối (shop mới 9999), số phiếu hoàn cuối (shop mới 0). Máy bán gửi kèm bootstrap / xin dải số (api/client.ts withWebsiteLast);
   * kế toán chỉ nâng bộ đếm lên ≥ số này → số đầu trên React nối tiếp website. Không có / lỗi đọc: null.
   */
  codeSeq?: WebsiteCodeSeq | null
  /**
   * [2026-12-23] G1: false = lớp kiểm phản hồi kế toán (api/inbound) chỉ ghi nhật ký, không chặn (wp-config TGS_POS_STRICT_INBOUND = false,
   * đường quay về). Không có / true = chặn (mặc định).
   */
  strictInbound?: boolean
  /**
   * [2026-12-24 Võ Hoàng] G5: nguồn chứng từ của shop (tgs_pos_source_mode, mặc định ketoan — chỉ quản trị mạng đổi). `local` = WP ghi gốc
   * đơn: các đường /pos/{bootstrap, catalog, stock, customers, orders, sequences/reserve, shifts} đi REST WP (api/client.ts localRoute).
   */
  sourceMode?: 'ketoan' | 'local'
  /**
   * [2027-01-02 Võ Hoàng] G10: shop nguồn `local` dùng voucher / đổi điểm khi gọi được kế toán (TGS_POS_Local_Voucher::enabled — mặc định bật;
   * tắt riêng shop: wp tgs-pos local-voucher disable, tắt cả mạng: TGS_POS_LOCAL_VOUCHER = false). Không có / false = chặn như trước G10.
   */
  localVoucher?: boolean
  /** [2026-12-26 Võ Hoàng] G9a: service worker giữ vỏ máy bán khi mất mạng (/pos/offline-sw.js) — chỉ shop nguồn `local` có. */
  offlineWorker?: string
  /** G9a: mọi tệp của bản dựng (manifest Vite) để service worker tải sẵn. */
  offlineAssets?: string[]
  /**
   * [2027-01-02 Võ Hoàng] G9c: shop nguồn `local` bật hàng chờ hoá đơn (TGS_POS_Einvoice_Queue). Máy không tới được website lúc phát
   * hành → giữ hoá đơn ở hàng chờ trên máy, có mạng lại gửi POST /einvoice/queue; bill in dòng "phát hành sau". Không có = như hôm nay.
   */
  einvoiceQueue?: boolean
}

/** Số cuối bộ đếm 'bt' của shop ở website (trang vỏ WP đưa). */
export type WebsiteCodeSeq = { shop: string; sale: number; return: number }

declare global {
  interface Window {
    __POS_BOOT__?: PosBoot
  }
}

export const BOOT: PosBoot | undefined = typeof window === 'undefined' ? undefined : window.__POS_BOOT__

export const ROUTER_BASENAME: string = BOOT?.basename ?? (import.meta.env.BASE_URL.replace(/\/$/, '') || '/')

export const MOCK_WORKER_URL: string = BOOT?.mockWorker ?? `${ROUTER_BASENAME.replace(/\/$/, '')}/mockServiceWorker.js`
