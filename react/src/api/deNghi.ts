// [2026-11-25 Võ Hoàng] API WP của form tạo / sửa đề nghị chuyển kho (thay trang pos-transfer-request-create) (đóng góp)
import type { components } from './schema'
import { wpRest } from './wpRest'
import { deNghiReady, dnLots, dnOptions, dnProducts, dnSave, type LoTon } from './deNghiKetoan'

// REST tgs_pos (namespace tgs-pos/v1, TGS_POS_De_Nghi_Rest) — mỗi đường chạy ĐÚNG handler AJAX cũ tgs_pos_poa_* của trang cũ (cùng
// kiểm tra: chi nhánh nhận, dòng hợp lệ, hạn dùng, kiểm lại tồn; chỉ sửa phiếu của shop lập hôm nay còn chờ duyệt), trả
// nguyên `data` của AJAX. Chi tiết phiếu để nạp form sửa: khoChuyen.request (GET /transfer-requests/{id}).
// [2026-11-26 Võ Hoàng] Khách không bắt buộc; shop POS React: tồn + danh sách chi nhánh nhận từ kế toán (TGS_POS_De_Nghi_Ketoan) (đóng góp)

type S = components['schemas']
export type RequestFormOptions = S['WpTransferRequestOptions']
export type RequestBranch = NonNullable<RequestFormOptions['branches']>[number]
/** [2026-12-03 Võ Hoàng] `units`: các ĐVT của danh mục máy bán (nối kế toán) để chọn ĐVT trên dòng; không có = chỉ đơn vị nhỏ nhất (đóng góp) */
export type RequestProduct = S['WpTransferRequestProduct'] & { units?: { unit: string; ratio: number; price?: number | null }[] }
export type RequestCustomer = S['WpTransferRequestCustomer']
export type RequestLine = S['WpTransferRequestLine']
export type RequestInput = S['WpTransferRequestInput']
export type RequestSaved = S['WpTransferRequestSaved']

// [2026-11-28 Võ Hoàng] NT-BH-056: nối kế toán thì đề nghị là phiếu KHO04 của kế toán (deNghiKetoan); chưa nối vẫn gọi website. Tìm khách vẫn ở website (đóng góp)
export const deNghi = {
  options: (signal?: AbortSignal) =>
    deNghiReady() ? dnOptions(signal) : wpRest<RequestFormOptions>('/transfer-requests/form-options', { signal }),
  products: (query: string, signal?: AbortSignal) =>
    deNghiReady()
      ? dnProducts(query, signal)
      : wpRest<{ rows: RequestProduct[] }>('/transfer-requests/products', { query: { query, limit: 20 }, signal }).then((r) => r.rows ?? []),
  customers: (q: string, signal?: AbortSignal) =>
    wpRest<{ rows: RequestCustomer[] }>('/transfer-requests/customers', { query: { q }, signal }).then((r) => r.rows ?? []),
  /** NT-BH-131: lô còn tồn theo mã (nối kế toán); chưa nối kế toán → không có (chỉ Tự động). */
  lots: (skus: readonly string[], signal?: AbortSignal): Promise<Map<string, LoTon[]>> => (deNghiReady() ? dnLots(skus, signal) : Promise.resolve(new Map())),
  /** `editId` > 0: sửa phiếu đó (POST /transfer-requests/{id}); 0: tạo phiếu mới. */
  save: (editId: number, body: RequestInput) =>
    deNghiReady() ? dnSave(editId, body) : wpRest<RequestSaved>(editId > 0 ? `/transfer-requests/${editId}` : '/transfer-requests', { method: 'POST', body }),
}
