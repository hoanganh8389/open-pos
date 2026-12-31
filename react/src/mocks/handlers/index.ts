import type { RequestHandler } from 'msw'
import { catalogHandlers } from './group-a/catalog'
import { authHandlers } from './group-b/auth'
import { backofficeHandlers } from './group-b/backoffice'
import { reportHandlers } from './group-b/reports' // [2026-11-26 Võ Hoàng] NT-BH-043: 5 báo cáo bán hàng gom ở máy chủ
import { bootstrapHandlers } from './group-b/bootstrap'
import { customerHandlers } from './group-b/customers'
import { orderHandlers } from './group-b/orders'
import { qrGatewayHandlers } from './group-b/qrGateway'
import { einvoiceHandlers } from './group-b/einvoice'
import { wpCustomerHandlers } from './group-b/wpCustomer'
import { corePolicyHandlers, wpBackofficeHandlers } from './group-b/wpBackoffice'
import { wpPaymentsHandlers } from './group-b/wpPayments'
import { wpKhoChuyenHandlers } from './group-b/wpKhoChuyen'
import { wpQuyHandlers } from './group-b/wpQuy'
import { wpKhoTonXuatHandlers } from './group-b/wpKhoTonXuat'
import { wpThietLapHandlers } from './group-b/wpThietLap'
import { wpDeNghiHandlers } from './group-b/wpDeNghi' // [2026-11-25 Võ Hoàng] form tạo / sửa đề nghị chuyển kho
import { wpEinvoiceThaoTacHandlers } from './group-b/wpEinvoiceThaoTac'
import { wpPasswordHandlers } from './group-b/wpPassword' // [2026-12-23 10:58 PM Võ Hoàng] chốt 23/12 mục 7: đổi mật khẩu trên POS
import { coreMaxRequestHandlers } from './group-b/coreMaxRequests' // [2026-11-25 Võ Hoàng] phiếu đăng ký tồn max MH17
import { coreKhoTransferHandlers } from './group-b/coreKhoTransfer' // [2026-11-25 Võ Hoàng] phiếu chuyển kho KHO01 (chuyển sang kho quà)
import { wpLocalSyncHandlers } from './group-b/wpLocalSync' // [2026-12-31 Võ Hoàng] hộp thư + đối soát shop local

// Nhóm endpoint giả. Chế độ hybrid: nhóm nào có tên trong VITE_API_REAL thì không giả,
// request đi thẳng API thật (docs 13 §1, §5).
const groups = {
  catalog: catalogHandlers,
  auth: authHandlers,
  bootstrap: bootstrapHandlers,
  customers: customerHandlers,
  orders: orderHandlers,
  backoffice: [...backofficeHandlers, ...reportHandlers],
  /** Cổng QR của WP (không phải module pos): chạy WP thật thì để `qrGateway` trong VITE_API_REAL. */
  qrGateway: qrGatewayHandlers,
  /** Hoá đơn điện tử: tra phiếu ở tgs_pos + AJAX của plugin Viettel (WP), invoice-buyer (PG). */
  einvoice: einvoiceHandlers,
  /** NT-BH-035: thêm khách không cần đơn qua WP (tgs_pos → cầu nối → kế toán). Chạy WP thật thì để `wpCustomer` trong VITE_API_REAL. */
  wpCustomer: wpCustomerHandlers,
  /** Màn thay trang phụ — REST tgs-pos/v1 của WP: Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo + giao dịch thanh toán, kiểm tra gửi thuế,
   * cấu hình QR. Chạy WP thật thì để `wpBackoffice` trong VITE_API_REAL. */
  // wpDeNghi đứng trước wpKhoChuyen: đường /transfer-requests/:id của wpKhoChuyen sẽ nhận nhầm /transfer-requests/products.
  wpBackoffice: [...wpBackofficeHandlers, ...wpPaymentsHandlers, ...wpDeNghiHandlers, ...wpKhoChuyenHandlers, ...wpQuyHandlers, ...wpKhoTonXuatHandlers, ...wpThietLapHandlers, ...wpEinvoiceThaoTacHandlers, ...wpLocalSyncHandlers, ...wpPasswordHandlers],
  /** Màn Chính sách bán hàng: GET /policies của Core kế toán. */
  corePolicies: corePolicyHandlers,
  /** 2 màn Đăng ký max: phiếu đăng ký tồn max MH17 của Core kế toán (/stock/max-requests, /stock/hierarchy). */
  coreMaxRequests: coreMaxRequestHandlers,
  /** Hộp "Chuyển sang kho quà" (hộp chọn quà): phiếu chuyển kho KHO01 của Core kế toán (POST /kho/transfers). */
  coreKhoTransfer: coreKhoTransferHandlers,
} satisfies Record<string, RequestHandler[]>

/**
 * `posModule`: các đường module `pos` của kế toán đã có (W1 S-MP-8, W2 S-MP-10 / S-MP-11). Để `posModule` trong VITE_API_REAL (cùng gốc API
 * `…/api/v1/m`) thì riêng các đường này đi kế toán thật, các đường khác của nhóm bootstrap / orders vẫn giả.
 */
export const POS_MODULE_ROUTES = [
  ['GET', '/pos/bootstrap'],
  ['POST', '/pos/sequences/reserve'],
  ['POST', '/pos/orders'],
  ['GET', '/pos/orders/:id'],
  // W2 (NT-BH-005): tra đơn, huỷ đơn chờ thanh toán, hoàn, đổi, khách. Tạo khách riêng (POST /pos/customers) chưa có ở module.
  ['GET', '/pos/orders/lookup'],
  ['POST', '/pos/orders/:id/cancel'],
  ['GET', '/pos/orders/:id/returnable'],
  ['GET', '/pos/returns'],
  ['POST', '/pos/returns'],
  // [2026-11-25 Võ Hoàng] NT-BH-030: yêu cầu trả quá hạn đi kế toán thật (thiếu thì bản hybrid dùng API giả — lỗi crypto.subtle trên trang http)
  ['POST', '/pos/return-approvals'],
  ['GET', '/pos/return-approvals/:id'],
  ['POST', '/pos/exchanges'],
  ['GET', '/pos/customers'],
  ['GET', '/pos/customers/lookup'],
  // [2026-12-23] NT-BH-029: nút "Tạo khách" ở màn bán — action pos.customer.check của module pos kế toán (GET /api/v1/m/pos/customers/check).
  // Thiếu dòng này nên bản hybrid cũ trả bằng MSW (dữ liệu giả) dù kế toán đã có API thật (RULE-4-F1).
  ['GET', '/pos/customers/check'],
  ['GET', '/pos/customers/:id/orders'],
  // NT-BH-006: danh mục, giá theo bảng giá chi nhánh, tồn của chi nhánh (khung nhìn Core 0109). Khuyến mãi vẫn giả (NT-BH-003).
  ['GET', '/pos/catalog/snapshot'],
  ['GET', '/pos/catalog/search'],
  ['GET', '/pos/catalog/barcode/:code'],
  ['GET', '/pos/stock'],
  // NT-BH-007 (W3): ca bán, danh sách đơn, tổng quan.
  ['GET', '/pos/shifts/current'],
  ['POST', '/pos/shifts/open'],
  ['POST', '/pos/shifts/close'],
  ['GET', '/pos/reports/orders'],
  ['GET', '/pos/reports/dashboard'],
  // [2026-11-26 Võ Hoàng] NT-BH-043: 5 báo cáo bán hàng gom ở máy chủ (dòng hàng, phiếu, thu tiền, theo danh mục, theo ngày).
  ['GET', '/pos/reports/sales-lines'],
  ['GET', '/pos/reports/sales-summary'],
  ['GET', '/pos/reports/collections'],
  ['GET', '/pos/reports/by-category'],
  ['GET', '/pos/reports/daily'],
  // NT-BH-009 / 010 / 011: QR (xác nhận do máy bán chuyển tiếp, gia hạn), người mua hoá đơn điện tử, tồn cả cửa hàng.
  ['POST', '/pos/orders/:id/qr/confirm'],
  ['POST', '/pos/orders/:id/qr/renew'],
  ['POST', '/pos/orders/:id/invoice-buyer'],
  ['GET', '/pos/stock/all'],
  // NT-BH-019 bước 2: chuyển dòng 0đ của đơn đã xong sang bill Z.
  ['POST', '/pos/orders/:id/lines/:lineId/move-to-z'],
  // NT-BH-020 bước 1: chính sách và điểm của khách ở module loyalty (client.ts moduleRoute đổi đường).
  ['GET', '/pos/loyalty/program'],
  ['GET', '/pos/customers/:id/loyalty'],
  // NT-BH-020 bước 2: tra voucher đổi điểm ở module loyalty.
  ['GET', '/pos/loyalty/vouchers/:code'],
  // NT-BH-025: lượt còn của chương trình khuyến mại có hạn mức ở cửa hàng (báo trước khi thanh toán).
  ['GET', '/pos/promo/quota'],
  // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088: hạn mức số lượng quà / hàng được giảm còn lại (đóng góp).
  ['GET', '/pos/promo/limits'],
  // NT-BH-026: voucher TGS / hãng của khách ở module voucher (client.ts moduleRoute đổi đường).
  ['GET', '/pos/vouchers/customer'],
] as const

export type HandlerGroup = keyof typeof groups | 'posModule'

function isPosModuleRoute(h: RequestHandler): boolean {
  const info = h.info as { method?: unknown; path?: unknown }
  const path = typeof info.path === 'string' ? info.path : ''
  return POS_MODULE_ROUTES.some(([m, p]) => info.method === m && path.endsWith(p))
}

export function handlersExcept(real: readonly string[] = []): RequestHandler[] {
  return Object.entries(groups)
    .filter(([name]) => !real.includes(name))
    .flatMap(([, handlers]) => handlers)
    .filter((h) => !real.includes('posModule') || !isPosModuleRoute(h))
}

export const handlers = handlersExcept()
