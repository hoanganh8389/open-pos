// [2026-12-22] API WP của màn "Theo dõi sản phẩm" (thay trang pos-expiring.php + AJAX tgs_pos_get_expiring_products)
import type { components } from './schema'
import { wpRest } from './wpRest'

// REST tgs_pos GET tgs-pos/v1/expiring-products (TGS_POS_Kho_Ton_Xuat_Rest::expiring_products → TGS_POS_Expiring_Products::payload):
// cùng hàm dữ liệu trang cũ gọi qua AJAX (days = 0). Số ngày còn lại tính ở máy chủ theo múi giờ cửa hàng; ngày đã dạng dd/mm/yyyy.
// Không có bản kế toán: lô / HSD là dữ liệu sản phẩm global của website, như trang cũ. Khoá snake_case như AJAX cũ.

type S = components['schemas']
export type ExpiringEntry = S['ExpiringEntry']
export type ExpiringProduct = S['ExpiringProduct']
export type ExpiringPayload = S['ExpiringProducts']
/** Bộ lọc HSD của trang cũ: Tất cả / Có HSD (máy chủ bỏ dòng không HSD). */
export type HsdFilter = 'all' | 'has_hsd'

export const expiringProducts = {
  list: (hsdFilter: HsdFilter, signal?: AbortSignal) =>
    wpRest.get<ExpiringPayload>('/expiring-products', { hsd_filter: hsdFilter }, signal),
}
