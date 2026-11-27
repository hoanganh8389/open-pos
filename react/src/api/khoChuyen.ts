// [2026-11-25 Võ Hoàng] API WP của các màn kho: phiếu chuyển kho, nhật ký thay đổi, đề nghị chuyển kho, báo cáo chuyển kho nội bộ (đóng góp)
import type { components } from './schema'
import { wpRest } from './wpRest'
import { deNghiReady, dnDetail, dnList } from './deNghiKetoan'
import { ktTransfer, ktTransferAction, ktTransfers, transferReady } from './khoChuyenKetoan'

// REST tgs_pos (namespace tgs-pos/v1, TGS_POS_Kho_Chuyen_Rest) — mỗi đường chạy ĐÚNG handler AJAX cũ của trang (cùng kiểm tra, mật
// khẩu, lớp dịch vụ, bảng), trả nguyên `data` của AJAX (khoá snake_case). Kiểu sinh từ openapi/pos.yaml (`npm run gen:api`).
// Màn hình gọi qua hook ở api/hooks/khoChuyen.ts.

type S = components['schemas']
export type TransferTicket = S['WpTransferTicket']
export type TransferList = S['WpTransferList']
export type TransferItem = S['WpTransferItem']
export type TransferDetail = S['WpTransferDetail']
export type TransferActionResult = S['WpTransferActionResult']
export type TransferLog = S['WpTransferLog']
export type TransferLogRow = S['WpTransferLogRow']
export type TransferReport = S['WpTransferReport']
export type TransferReportRow = S['WpTransferReportRow']
export type TransferRequestRow = S['WpTransferRequestRow']
export type TransferRequestList = S['WpTransferRequestList']
export type TransferRequestDetail = S['WpTransferRequestDetail']
export type TransferRequestItem = S['WpTransferRequestItem']

export type TransferDirection = 'all' | 'in' | 'out'
export type TransferStatus = 'all' | 'pending' | 'approved' | 'rejected'
export type TransferQuery = {
  direction: TransferDirection
  status: TransferStatus
  date_from: string
  date_to: string
  page: number
  per_page: number
}
export type TransferRequestQuery = {
  page: number
  created_from: string
  created_to: string
  status: string
  /** Lọc cột của lưới cũ (column_filters). */
  code?: string
  from_shop?: string
  to_shop?: string
}

/** Thao tác trên một phiếu chuyển kho (đường POST /internal-transfers/{id}/{op}). */
export type TransferOp =
  | { op: 'approve'; note?: string; /** Chỉ phiếu kế toán: số thực nhận theo item_id (thiếu = nhận đủ). */ received?: Record<string, number> }
  | { op: 'reject'; password: string; reason?: string }
  | { op: 'restore'; password: string }
  | { op: 'unapprove'; password: string }
  | { op: 'notes'; note: string; item_notes: Record<string, string> }

export const khoChuyen = {
  // [2026-11-28 Võ Hoàng] nối kế toán thì danh sách / chi tiết / nhận / từ chối là phiếu KHO01 của kế toán; nhật ký website không áp dụng (đóng góp)
  transfers: (q: TransferQuery, signal?: AbortSignal) =>
    transferReady() ? ktTransfers(q, signal) : wpRest<TransferList>('/internal-transfers', { query: q, signal }),
  transfer: (id: number, signal?: AbortSignal) =>
    transferReady() ? ktTransfer(id, signal) : wpRest<TransferDetail>(`/internal-transfers/${id}`, { signal }),
  transferAction: (id: number, action: TransferOp) => {
    if (transferReady()) return ktTransferAction(id, action)
    const { op, ...body } = action
    if (op === 'approve') delete (body as { received?: unknown }).received
    return wpRest<TransferActionResult>(`/internal-transfers/${id}/${op}`, { method: 'POST', body })
  },
  transferLog: (signal?: AbortSignal) =>
    transferReady() ? Promise.resolve<TransferLog>({ rows: [], count: 0 }) : wpRest<TransferLog>('/internal-transfers/log', { query: { limit: 300 }, signal }),
  transferReport: (q: Omit<TransferQuery, 'per_page'> & { per_page?: number }, signal?: AbortSignal) =>
    wpRest<TransferReport>('/internal-transfers/report', { query: q, signal }),

  // [2026-11-28 Võ Hoàng] NT-BH-056: nối kế toán thì danh sách / chi tiết đề nghị đọc KHO04 của kế toán; "xoá toàn bộ" không có ở kế toán (đóng góp)
  requests: (q: TransferRequestQuery, signal?: AbortSignal) =>
    deNghiReady() ? dnList(q, signal) : wpRest<TransferRequestList>('/transfer-requests', { query: q, signal }),
  request: (id: number, signal?: AbortSignal) =>
    deNghiReady() ? dnDetail(id, signal) : wpRest<TransferRequestDetail>(`/transfer-requests/${id}`, { signal }),
  deleteAllRequests: (password: string) =>
    deNghiReady()
      ? Promise.reject(new Error('Đề nghị ở kế toán không xoá hàng loạt — huỷ từng đề nghị đang chờ (KHO04).'))
      : wpRest<{ message: string; deleted_headers?: number; deleted_items?: number }>('/transfer-requests/delete-all', { method: 'POST', body: { password } }),
}
