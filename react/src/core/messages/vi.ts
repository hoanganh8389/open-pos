import type { ErrorCode } from '@tgs/pos-core'

// Câu hiển thị theo mã lỗi (docs 06 §1). Mã client chưa biết thì dùng `message` của server.

// [2026-12-22] SEC-01/02/03/07: website từ chối tài khoản không được dùng máy bán của cửa hàng (TGS_POS_Permission, 403).
type ClientCode = 'NETWORK_ERROR' | 'SERVER_ERROR' | 'BAD_RESPONSE' | 'POS-AUTH-FORBIDDEN_SITE'

const messages: Partial<Record<ErrorCode | ClientCode, string>> = {
  NETWORK_ERROR: 'Mất kết nối tới máy chủ. Kiểm tra mạng rồi thử lại.',
  SERVER_ERROR: 'Máy chủ đang lỗi. Thử lại sau ít phút.',
  BAD_RESPONSE: 'Máy chủ trả về dữ liệu không đọc được.',
  UNAUTHORIZED: 'Phiên đăng nhập đã hết. Vui lòng đăng nhập lại.',
  FORBIDDEN: 'Bạn không có quyền thực hiện thao tác này.',
  'POS-AUTH-FORBIDDEN_SITE': 'Tài khoản này không được dùng máy bán của cửa hàng này. Nhờ quản trị thêm bạn vào cửa hàng hoặc cấp quyền POS.',
  OUT_OF_STOCK: 'Không đủ tồn cho một số mặt hàng.',
  PRICE_CHANGED: 'Giá hoặc khuyến mãi vừa thay đổi. Kiểm tra lại giỏ hàng.',
  TAX_NOT_DECLARED: 'Có mặt hàng chưa khai thuế suất.',
  NOT_SELLABLE: 'Có mặt hàng chỉ dùng cho xuất điều chỉnh, không bán được.',
  PROMOTION_INCOMPLETE: 'Còn khuyến mãi chưa chọn đủ quà.',
  GIFT_NOT_APPROVED: 'Quà ngoài chưa được duyệt.',
  // GIFT_TAX_SKU: không có câu cố định, dùng câu của server vì câu đó nêu đúng mã đang tặng sai.
  DUPLICATE_SALE_SUSPECTED: 'Có đơn cùng số tiền vừa bán. Xác nhận đây không phải đơn trùng.',
  BELOW_MIN_TOTAL: 'Tổng đơn thấp hơn mức tối thiểu.',
  CASH_INSUFFICIENT: 'Tiền khách đưa ít hơn số phải thu.',
  SALE_WINDOW_CLOSED: 'Ngoài khung giờ bán hàng.',
  RETURN_EXPIRED: 'Đơn đã quá hạn hoàn.',
  QR_EXPIRED: 'Mã QR đã hết hạn. Tạo mã mới.',
  PAYMENT_MISMATCH: 'Số tiền ngân hàng báo về không khớp với đơn.',
  APPROVAL_REQUIRED: 'Cần quản lý xác nhận.',
  IN_PROGRESS: 'Đơn đang được xử lý, đợi trong giây lát…',
  IDEMPOTENCY_MISMATCH: 'Yêu cầu gửi lại không khớp lần đầu. Tải lại đơn trước khi thử tiếp.',
  SOURCE_A_UNAVAILABLE: 'Không lấy được dữ liệu hàng hoá mới nhất. Đang dùng dữ liệu đã lưu.',
}

// [2026-11-28 10:45 AM Võ Hoàng] NT-BH-055: FORBIDDEN có câu riêng của máy chủ (vd "Tài khoản này chỉ xem được số của chi nhánh …")
// thì hiện câu đó — câu chung "Bạn không có quyền…" không cho biết vì sao / phải làm gì (đóng góp)
/** Mã lỗi có câu máy chủ nói rõ hơn câu chung: dùng câu máy chủ nếu có (bỏ câu tiếng Anh chung kiểu "Forbidden"). */
const PREFER_SERVER = new Set(['FORBIDDEN', 'POS-AUTH-FORBIDDEN_SITE'])

export function messageFor(code: string, serverMessage?: string): string {
  const server = serverMessage?.trim()
  if (server && PREFER_SERVER.has(code) && !/^forbidden\.?$/i.test(server)) return server
  return messages[code as keyof typeof messages] ?? serverMessage ?? 'Đã có lỗi xảy ra.'
}
