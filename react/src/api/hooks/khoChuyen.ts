// [2026-11-25 Võ Hoàng] Hook dữ liệu các màn kho: phiếu chuyển kho, nhật ký thay đổi, đề nghị chuyển kho, báo cáo chuyển kho nội bộ (đóng góp)
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { khoChuyen, type TransferOp, type TransferQuery, type TransferRequestQuery } from '../khoChuyen'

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

export function useDeleteAllTransferRequests() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (password: string) => khoChuyen.deleteAllRequests(password),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['khoChuyen', 'requests'] }),
  })
}
