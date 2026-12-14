// [2026-11-25 Võ Hoàng] Hook dữ liệu các màn kho: phiếu chuyển kho, nhật ký thay đổi, đề nghị chuyển kho, báo cáo chuyển kho nội bộ (đóng góp)
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { dnApproveReceive, dnCanApproveReceive, dnRejectReceive, deNghiReady, isReceiveDecidable } from '../deNghiKetoan'
import { khoChuyen, type TransferOp, type TransferQuery, type TransferRequestQuery, type TransferRequestRow, type TransferTicket } from '../khoChuyen'

// Khoá gốc 'khoChuyen': mở lại tab thì làm mới (PageTabHost TAB_DATA). Thao tác ghi xong làm mới cả danh sách lẫn báo cáo.

export function useTransfers(q: TransferQuery) {
  return useQuery({
    queryKey: ['khoChuyen', 'transfers', q],
    queryFn: ({ signal }) => khoChuyen.transfers(q, signal),
    enabled: !q.date_from || !q.date_to || q.date_from <= q.date_to,
    placeholderData: keepPreviousData,
    retry: false,
  })
}

export function useTransferDetail(id: number | null) {
  return useQuery({
    queryKey: ['khoChuyen', 'transfer', id],
    queryFn: ({ signal }) => khoChuyen.transfer(id!, signal),
    enabled: id !== null && id > 0,
    retry: false,
  })
}

export function useTransferAction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({ id, action }: { id: number; action: TransferOp }) => khoChuyen.transferAction(id, action),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['khoChuyen'] }),
  })
}

export function useTransferLog(enabled = true) {
  return useQuery({
    queryKey: ['khoChuyen', 'log'],
    queryFn: ({ signal }) => khoChuyen.transferLog(signal),
    enabled,
    retry: false,
  })
}

export function useTransferReport(q: Omit<TransferQuery, 'per_page'>) {
  return useQuery({
    queryKey: ['khoChuyen', 'report', q],
    queryFn: ({ signal }) => khoChuyen.transferReport({ ...q, per_page: 50 }, signal),
    enabled: !q.date_from || !q.date_to || q.date_from <= q.date_to,
    placeholderData: keepPreviousData,
    retry: false,
  })
}

export function useTransferRequests(q: TransferRequestQuery) {
  return useQuery({
    queryKey: ['khoChuyen', 'requests', q],
    queryFn: ({ signal }) => khoChuyen.requests(q, signal),
    placeholderData: keepPreviousData,
    retry: false,
  })
}

export function useTransferRequestDetail(id: number | null) {
  return useQuery({
    queryKey: ['khoChuyen', 'request', id],
    queryFn: ({ signal }) => khoChuyen.request(id!, signal),
    enabled: id !== null && id > 0,
    retry: false,
  })
}

// [2026-12-09 11:45 PM Võ Hoàng] NGHIEM-THU — NT-BH-107: shop nhận duyệt / từ chối đề nghị chuyển về mình (đóng góp)
export function useCanApproveReceive(enabled: boolean) {
  return useQuery({
    queryKey: ['khoChuyen', 'canApproveReceive'],
    queryFn: ({ signal }) => dnCanApproveReceive(signal),
    enabled: enabled && deNghiReady(),
    staleTime: 5 * 60_000,
    retry: false,
  })
}

export function useRequestReceiveDecision() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (v: { id: number; op: 'approve'; note?: string } | { id: number; op: 'reject'; reason: string }) =>
      v.op === 'approve' ? dnApproveReceive(v.id, v.note) : dnRejectReceive(v.id, v.reason),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['khoChuyen'] }),
  })
}

export function useDeleteAllTransferRequests() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (password: string) => khoChuyen.deleteAllRequests(password),
    // [2026-12-02 Võ Hoàng] làm mới cả màn Chuyển kho (gộp) (đóng góp)
    onSuccess: () => qc.invalidateQueries({ queryKey: ['khoChuyen'] }),
  })
}

// [2026-12-02 Võ Hoàng] Màn "Chuyển kho" (gộp, theo luồng): tải hết đề nghị + phiếu chuyển kho trong khoảng ngày (mỗi bên tối đa 20
// trang × 50) để ghép ở máy. Đề nghị lùi sớm hơn REQUEST_LOOKBACK ngày: phiếu trong khoảng của đề nghị lập hôm trước vẫn ghép được (đóng góp)
const FLOW_MAX_PAGES = 20
export const REQUEST_LOOKBACK = 30

const shiftIso = (iso: string, days: number) => {
  const d = new Date(`${iso}T00:00:00`)
  if (Number.isNaN(d.getTime())) return iso
  d.setDate(d.getDate() + days)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

export async function loadTransferFlow(from: string, to: string, signal?: AbortSignal) {
  const requests: TransferRequestRow[] = []
  const tickets: TransferTicket[] = []
  const reqFrom = from ? shiftIso(from, -REQUEST_LOOKBACK) : ''
  await Promise.all([
    (async () => {
      for (let page = 1, pages = 1; page <= pages && page <= FLOW_MAX_PAGES; page++) {
        const r = await khoChuyen.requests({ page, created_from: reqFrom, created_to: to, status: '' }, signal)
        requests.push(...r.rows)
        pages = Number(r.pagination?.total_pages) || 1
      }
    })(),
    (async () => {
      for (let page = 1, pages = 1; page <= pages && page <= FLOW_MAX_PAGES; page++) {
        const r = await khoChuyen.transfers({ direction: 'all', status: 'all', date_from: from, date_to: to, page, per_page: 50 }, signal)
        tickets.push(...r.items)
        pages = Number(r.pagination?.pages) || 1
      }
    })(),
  ])
  return { requests, tickets }
}

export function useTransferFlow(from: string, to: string) {
  return useQuery({
    queryKey: ['khoChuyen', 'flow', from, to],
    queryFn: ({ signal }) => loadTransferFlow(from, to, signal),
    enabled: !from || !to || from <= to,
    placeholderData: keepPreviousData,
    retry: false,
  })
}

/**
 * [2026-12-10 Võ Hoàng] chốt 09/12 đợt 2 mục 3: số trên tab ghim "Phiếu chuyển kho" = phiếu chuyển đến shop đang chờ nhận + đề nghị
 * chuyển về shop đang chờ shop duyệt (khi vé có quyền duyệt nhận). Hỏi lại mỗi phút (đóng góp)
 */
export function useTransferBadge(enabled: boolean) {
  const canDecide = useCanApproveReceive(enabled).data === true
  const inbound = useQuery({
    queryKey: ['khoChuyen', 'badge', 'in'],
    queryFn: ({ signal }) => khoChuyen.transfers({ direction: 'in', status: 'pending', date_from: '', date_to: '', page: 1, per_page: 1 }, signal),
    enabled,
    refetchInterval: 60_000,
    retry: false,
  })
  const requests = useQuery({
    queryKey: ['khoChuyen', 'badge', 'requests'],
    queryFn: ({ signal }) => khoChuyen.requests({ page: 1, created_from: '', created_to: '', status: 'pending' }, signal),
    enabled: enabled && canDecide,
    refetchInterval: 60_000,
    retry: false,
  })
  const receipts = inbound.data?.summary.in_pending ?? 0
  const approvals = canDecide ? (requests.data?.rows ?? []).filter(isReceiveDecidable).length : 0
  return { receipts, approvals, total: receipts + approvals }
}
