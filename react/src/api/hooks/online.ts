// [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: đơn online ở máy bán — danh sách, chi tiết (hội thoại, khiếu nại, yêu cầu), xác nhận / giao / huỷ theo loại, báo bot, lập tay (đóng góp)
// [2026-12-25 10:15 AM Võ Hoàng] NGHIEM-THU — NT-BH-145 / 146 / 147: phản hồi của khách chưa xem (unseen, bộ lọc feedback, chuông + thông báo khi tăng), sửa đơn,
//   đã xem; fanpage / nhân viên trực page; đơn được chia (đóng góp)
import { useEffect, useRef } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { toast } from 'sonner'
import { uuidv7 } from '@tgs/pos-core'
import { chime, onlineFocus } from '@/features/online/onlineFocus'
import { pageTabs } from '@/features/sale/legacy/pageTabs'
import { api, request } from '../client'

export type OnlineLine = { sku: string; name: string; unitName: string; qty: number; price: number }
export type OnlineStatus = 'new' | 'confirmed' | 'shipping' | 'done' | 'cancelled'
export type CancelKind = 'customer' | 'bom' | 'shop'
export type PaymentNotice = { amount?: number; transactionRef?: string; method?: string; note?: string; fileId?: string; at?: string }
export type OnlineOrder = {
  id: string; code: string; branchCode: string; source: string; externalRef: string | null
  customerName: string; phone: string; address: string; note: string; shipFee: number
  lines: OnlineLine[]; status: OnlineStatus; statusLabel?: string; statusAt?: string
  cancelKind?: CancelKind | null; cancelReason: string | null; cancelledAt: string | null
  orderId: string | null; orderCode: string | null
  paymentNotice?: PaymentNotice | null
  createdBy: string; createdByName: string | null; createdAt: string
  /** Số lần SĐT này đã bom hàng (đơn khác, huỷ loại khách bom). */
  bomCount: number
  /** Yêu cầu bot gửi lúc đang giao chưa duyệt / khiếu nại chưa xong. */
  openRequests?: number; openComplaints?: number
  /** [2026-12-11 02:37 PM Võ Hoàng] NGHIEM-THU — NT-BH-114: giờ hẹn lại + ghi chú (đơn Mới / Đã xác nhận, giữ trạng thái) (đóng góp) */
  appointmentAt?: string | null; appointmentNote?: string | null
  /** NT-BH-145: số việc phía khách chưa xem + việc mới nhất. */
  unseen?: number; lastFeedbackKind?: string | null; lastFeedbackAt?: string | null
  /** NT-BH-146: fanpage + nhân viên trực page (bot gửi). */
  pageName?: string | null; agentName?: string | null
  /** NT-BH-147: lần chia / chuyển cửa hàng gần nhất. */
  assignedAt?: string | null; assignedByName?: string | null
  /** NT-BH-148: đơn tự chia theo cửa hàng bot gửi (người chia = người bật công tắc). */
  assignedAuto?: boolean
}
export type OnlineFile = { id: string; fileName: string | null; contentType: string | null; stored: boolean; sourceUrl: string | null }
export type OnlineMessage = { id: string; at: string; sender: 'customer' | 'bot' | 'staff' | string; text: string; file?: OnlineFile }
export type OnlineEvent = { id: number; kind: string; side: 'bot' | 'shop'; data: Record<string, unknown>; actorName: string | null; at: string }
export type OnlineComplaint = { id: string; kind: string; content: string; fileIds: string[]; status: 'new' | 'processing' | 'resolved'; result: string | null; createdAt: string; updatedAt: string }
export type OnlineRequest = { id: string; kind: 'update' | 'cancel'; payload: Record<string, unknown>; status: 'open' | 'accepted' | 'rejected'; note: string | null; createdAt: string; resolvedAt: string | null }
export type OnlineDetail = OnlineOrder & { messages: OnlineMessage[]; events: OnlineEvent[]; complaints: OnlineComplaint[]; requests: OnlineRequest[] }
export type OnlineFilter = OnlineStatus | 'open' | 'attention' | 'feedback' | 'any'
export type OnlineCounts = { new: number; confirmed: number; shipping: number; requests: number; complaints: number; feedback: number }
export type OnlinePatch = Partial<Pick<OnlineOrder, 'customerName' | 'phone' | 'address' | 'note' | 'shipFee' | 'lines'>>
export type OnlineManual = { branch: string; customerName: string; phone: string; address: string; note: string; shipFee: number; lines: { sku: string; name: string; unitName: string; qty: number; price: number }[] }

export const ONLINE_MANUAL_SOURCE = 'tay'
const ZERO: OnlineCounts = { new: 0, confirmed: 0, shipping: 0, requests: 0, complaints: 0, feedback: 0 }
const enc = encodeURIComponent

export function useOnlineOrders(status: OnlineFilter, q = '', enabled = true) {
  return useQuery({
    queryKey: ['online', 'list', status, q],
    queryFn: async ({ signal }) => {
      const r = await request<OnlineOrder[]>('/pos/online-orders', { query: { status, ...(q.trim() ? { q: q.trim() } : {}) }, signal })
      const meta = (r.meta ?? {}) as { newCount?: number; counts?: Partial<OnlineCounts> }
      return { rows: r.data, newCount: Number(meta.newCount ?? 0), counts: { ...ZERO, ...meta.counts } }
    },
    enabled,
    refetchInterval: 30_000,
    retry: false,
  })
}

/**
 * Số việc chờ shop (đơn Mới + yêu cầu chưa duyệt + khiếu nại chưa xong + đơn có phản hồi chưa xem) — số trong ngoặc ở tab ghim, có số thì tab nhấp nháy.
 * NT-BH-145: số đơn có phản hồi chưa xem TĂNG so với lần tải trước → tiếng chuông + thông báo "Xem" (mở tab Đơn online, lọc phản hồi). Chạy cả khi đang ở màn bán.
 */
export function useOnlineBadge(enabled: boolean) {
  const data = useOnlineOrders('open', '', enabled).data
  const feedback = data?.counts.feedback
  const prev = useRef<number | null>(null)
  useEffect(() => {
    if (feedback === undefined) return
    const before = prev.current
    prev.current = feedback
    if (before === null || feedback <= before) return
    chime()
    toast.warning(`Khách vừa phản hồi ${feedback - before} đơn online (sửa / huỷ / nhắn / khiếu nại).`, {
      duration: 15_000,
      action: { label: 'Xem', onClick: () => { onlineFocus.set(); const t = pageTabs.get().tabs.find((x) => x.route === 'online-orders'); if (t) pageTabs.activate(t.id) } },
    })
  }, [feedback])
  return data?.newCount ?? 0
}

export function useOnlineDetail(id: string | null) {
  return useQuery({
    queryKey: ['online', 'detail', id],
    queryFn: ({ signal }) => api.get<OnlineDetail>(`/pos/online-orders/${enc(id!)}`, undefined, signal),
    enabled: !!id,
    refetchInterval: 30_000,
  })
}

/** Ảnh / tệp đính kèm (hội thoại, chuyển khoản, khiếu nại) — dữ liệu base64. */
export function useOnlineFile(onlineId: string, fileId: string | null) {
  return useQuery({
    queryKey: ['online', 'file', onlineId, fileId],
    queryFn: ({ signal }) => api.get<{ fileName: string; contentType: string; dataBase64: string | null; sourceUrl: string | null }>(
      `/pos/online-orders/${enc(onlineId)}/files/${enc(fileId!)}`, undefined, signal),
    enabled: !!fileId,
    staleTime: Infinity,
  })
}

function useOnlineWrite<V, R>(fn: (v: V) => Promise<R>) {
  const qc = useQueryClient()
  return useMutation({ mutationFn: fn, onSuccess: () => void qc.invalidateQueries({ queryKey: ['online'] }) })
}
const post = (path: string, body: unknown) => api.post<OnlineDetail>(path, body, { idempotencyKey: uuidv7() }).then((r) => r.data)

export const useCreateOnline = () => useOnlineWrite((v: OnlineManual) => api.post<OnlineOrder>('/pos/online-orders', { id: uuidv7(), ...v }, { idempotencyKey: uuidv7() }).then((r) => r.data))
export const useOnlineStatus = () => useOnlineWrite((v: { id: string; to: 'confirmed' | 'shipping' }) => post(`/pos/online-orders/${enc(v.id)}/status`, { to: v.to }))
export const useCancelOnline = () => useOnlineWrite((v: { id: string; kind: CancelKind; reason: string }) => post(`/pos/online-orders/${enc(v.id)}/cancel`, { kind: v.kind, reason: v.reason }))
// [2026-12-11 02:37 PM Võ Hoàng] NGHIEM-THU — NT-BH-114: Hẹn lại — POST /online-orders/:id/reschedule { at: ISO có múi giờ, note } (đóng góp)
export const useRescheduleOnline = () => useOnlineWrite((v: { id: string; at: string; note: string }) => post(`/pos/online-orders/${enc(v.id)}/reschedule`, { at: v.at, note: v.note }))
export const useOnlineNotice = () => useOnlineWrite((v: { id: string; text: string; topic: 'info' | 'out_of_stock' | 'delay' }) => post(`/pos/online-orders/${enc(v.id)}/notice`, { text: v.text, topic: v.topic }))
export const useOnlineComplaint = () => useOnlineWrite((v: { complaintId: string; status: OnlineComplaint['status']; result?: string }) =>
  post(`/pos/online-complaints/${enc(v.complaintId)}`, { status: v.status, ...(v.result ? { result: v.result } : {}) }))
export const useOnlineRequest = () => useOnlineWrite((v: { requestId: string; accept: boolean; note?: string }) =>
  post(`/pos/online-requests/${enc(v.requestId)}`, { accept: v.accept, ...(v.note ? { note: v.note } : {}) }))

// [2026-12-25 10:15 AM Võ Hoàng] NGHIEM-THU — NT-BH-145: sửa đơn Mới / Đã xác nhận (chỉ gửi trường đổi); mở chi tiết → đã xem (đóng góp)
export const useUpdateOnline = () => useOnlineWrite((v: { id: string; patch: OnlinePatch }) => post(`/pos/online-orders/${enc(v.id)}/update`, { patch: v.patch }))
export const useOnlineSeen = () => useOnlineWrite((v: { id: string }) => api.post<{ changed: boolean }>(`/pos/online-orders/${enc(v.id)}/seen`, {}, { idempotencyKey: uuidv7() }).then((r) => r.data))

/** Báo đơn online vừa Hoàn tất (thanh toán) — làm mới số ở tab. */
export const refreshOnline = (qc: ReturnType<typeof useQueryClient>) => void qc.invalidateQueries({ queryKey: ['online'] })
