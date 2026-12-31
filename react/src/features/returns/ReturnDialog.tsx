import { useMemo, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import { QTY_DECIMALS, formatQty, formatVnd, policyMainSkus, requiredGiftReturns, uuidv7 } from '@tgs/pos-core'
import { ApiError, CORE_BASE, request } from '@/api/client'
import { useBootstrap } from '@/application/useBootstrap'
import { useReturnable } from '@/api/hooks/backoffice'
import type { ReturnApprovalDraft, ReturnApprovalRequest, ReturnDraft, ReturnOrder } from '@/api/types'
import { hydrateCart, useCart } from '@/features/cart/store'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { NumberCell } from '@/shared/ui/NumberCell'
import { useBackToSale } from '@/features/sale/header/openPage'
import { Select } from '@/shared/ui/page'
import { refundFor } from './refund'
import { CONDITION_LABEL, returnErrorMessage, taxInvoiceNotice, type ReturnCondition } from './returnErrors'

// Hoàn hàng từ đơn cũ (POS cũ: prepare_return_order → commit_return_order). Chọn số lượng từng dòng, tiền hoàn tính
// sẵn theo số khách đã trả; hoàn bằng tiền mặt hoặc chuyển khoản.
// #22 (họp kế toán 04/11): quà trả theo hàng chính (tự điền số quà phải trả); quá hạn đổi trả phải có người duyệt + lý
// do; đơn của shop khác chỉ hoàn được khi cùng MST. "Đổi hàng": giữ phiếu hoàn này làm phần đối trừ, mở hoá đơn mới ở
// màn bán; khi thanh toán, phiếu hoàn + đơn mới gửi cùng lúc (POST /pos/exchanges).
// NT-BH-024: mỗi dòng chọn tình trạng (Nguyên vẹn → kho bán; Lỗi – hết hạn → kho hàng trả lại của cửa hàng); quà đổi điểm
// không trả được; đơn đã xuất hoá đơn có MST thì không trả / đổi ở quầy (chuyển kế toán).
// NT-BH-030: đơn của shop cùng MST chi nhánh hoàn được ở shop này. Quá hạn: không gõ tên người duyệt nữa — bấm "Gửi yêu cầu trả
// quá hạn" (đủ dòng, SL, tình trạng, lý do), kế toán trưởng duyệt / từ chối ở màn kế toán (BH14); hộp hiện trạng thái chờ / đã
// duyệt / bị từ chối (lý do). Đã duyệt: dòng điền sẵn theo yêu cầu, khoá sửa, phiếu gửi kèm approvalId.
// NT-BH-070 (H2, chốt 29/11): shop này không nhận trả / đổi hàng shop khác (công tắc ở Cài đặt bán hàng BH17) → máy chủ gửi `crossShop.needApproval`;
// thu ngân bấm "Gửi yêu cầu trả / đổi khác shop" (cùng luồng duyệt trả quá hạn), kế toán trưởng duyệt xong thì trả / đổi được đúng đơn đó, một lần.
// NT-BH-038: quà của khuyến mại Core (dòng quà có policyKey, không promotionId) cũng trả theo hàng chính — hàng chính đọc từ nội dung
// chương trình (GET /api/v1/policies tại ngày bán, shop bán; cùng luật máy chủ). Không đọc được → mọi dòng không phải quà (như máy chủ).

type PolicyItem = { policyKey: string; version: number; ruleContract: string; params: unknown }
/** NT-BH-070: trường mới của máy chủ (chưa có trong hợp đồng sinh tự động). */
type CrossShopInfo = { crossShop?: { needApproval: boolean; orderBranchCode: string; orderBranchName?: string } | null }
type ApprovalKind = ReturnApprovalRequest & { kind?: 'cross_shop' | 'late' }

type Props = { orderId: string | null; onClose: () => void; onDone?: (r: ReturnOrder) => void }

export function ReturnDialog({ orderId, onClose, onDone }: Props) {
  return (
    <Dialog open={orderId !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-3xl">{orderId && <ReturnForm key={orderId} orderId={orderId} onClose={onClose} onDone={onDone} />}</DialogContent>
    </Dialog>
  )
}

function ReturnForm({ orderId, onClose, onDone }: { orderId: string; onClose: () => void; onDone?: (r: ReturnOrder) => void }) {
  const info = useReturnable(orderId)
  const boot = useBootstrap()
  const queryClient = useQueryClient()
  const methods = (boot.data?.paymentMethods ?? []).filter((m) => m.kind === 'cash' || m.kind === 'transfer')
  const [qty, setQty] = useState<Record<string, number>>({})
  const [cond, setCond] = useState<Record<string, ReturnCondition>>({})
  const [method, setMethod] = useState('')
  const [reason, setReason] = useState('')
  const [note, setNote] = useState('')
  // Một lần mở hộp = một phiếu hoàn: bấm lại (mạng chập chờn) gửi cùng id + key, server không tạo hai phiếu.
  const [ids] = useState(() => ({ id: uuidv7(), key: uuidv7() }))
  const [sending, setSending] = useState(false)
  const backToSale = useBackToSale()

  const lines = useMemo(() => info.data?.lines ?? [], [info.data])
  const coreKeys = useMemo(() => [...new Set(lines.filter((l) => l.isGift && !l.promotionId && l.policyKey).map((l) => l.policyKey!))], [lines])
  const orderDate = info.data?.order.businessDate
  const orderBranch = info.data?.orderBranchCode ?? info.data?.order.branch?.code ?? ''
  const policies = useQuery({
    queryKey: ['policies', 'list', orderDate, orderBranch],
    enabled: coreKeys.length > 0 && !!orderDate,
    staleTime: 60_000,
    queryFn: async ({ signal }) =>
      (await request<{ items: PolicyItem[] }>('/policies', { base: CORE_BASE, signal, query: { at: orderDate!, branch: orderBranch, channel: 'pos', domain: 'sale' } })).data.items,
  })
  const late = !!info.data?.late
  // NT-BH-070: shop này đang không nhận trả / đổi hàng shop khác → cần yêu cầu trả / đổi khác shop được duyệt.
  const crossNeed = (info.data as (typeof info.data & CrossShopInfo) | undefined)?.crossShop?.needApproval === true
  const needApproval = late || crossNeed
  // Yêu cầu gần nhất chưa dùng ở shop này (server xếp mới nhất trước) — đúng loại: khác shop khi bị công tắc chặn, còn lại trả quá hạn.
  const pendingReq: ReturnApprovalRequest | null =
    (info.data?.approvals ?? []).find((a) => a.status !== 'used' && ((a as ApprovalKind).kind === 'cross_shop') === crossNeed) ?? null
  // Đã duyệt: dòng / SL / tình trạng / lý do lấy đúng theo yêu cầu (phiếu phải khớp nội dung đã duyệt), không sửa được.
  const approved = needApproval && pendingReq?.status === 'approved' ? pendingReq : null
  const approvedLine = (lineId: string) => approved?.lines.find((l) => l.lineId === lineId)
  // Quà phải trả kèm theo số hàng chính đang chọn (cùng hàm với server).
  const need = useMemo(
    () =>
      requiredGiftReturns(
        lines.filter((l) => !l.loyaltyGift).map((l) => ({ lineId: l.lineId, sku: l.sku, isGift: l.isGift, ...(l.promotionId ? { promotionId: l.promotionId } : {}), ...(l.policyKey ? { policyKey: l.policyKey } : {}), ...(l.giftKey ? { giftKey: l.giftKey } : {}), soldQty: l.soldQty, returnedQty: l.returnedQty })),
        new Map(Object.entries(qty)),
        (id) => info.data?.promoSkus?.[String(id)] ?? null,
        (key) => policyMainSkus(policies.data?.find((p) => p.policyKey === key)),
      ),
    [lines, qty, info.data, policies.data],
  )
  const effQty = (lineId: string) => (approved ? approvedLine(lineId)?.qty ?? 0 : Math.max(qty[lineId] ?? 0, need.get(lineId) ?? 0))
  const condOf = (lineId: string): ReturnCondition => (approved ? approvedLine(lineId)?.condition ?? 'good' : cond[lineId] ?? 'good')
  const reasonText = reason.trim() || approved?.reason || ''
  const picked = lines.filter((l) => effQty(l.lineId) > 0)
  const total = picked.reduce((t, l) => t + refundFor(l, effQty(l.lineId)), 0)
  // Mặc định hoàn tiền mặt như POS cũ (danh mục kế toán có thể xếp chuyển khoản lên trước).
  const refundMethod = method || methods.find((m) => m.kind === 'cash')?.code || methods[0]?.code || ''
  const taxInvoice = info.data?.taxInvoice ?? null
  // NT-BH-070: chặn vì công tắc khác shop không còn là chặn cứng — thay bằng yêu cầu duyệt (câu máy chủ vẫn hiện khi chưa duyệt).
  const blockers = (info.data?.blockers ?? []).filter((b) => !(crossNeed && b.code === 'OTHER_SHOP'))
  const crossNotice = crossNeed && !approved ? (info.data?.blockers ?? []).find((b) => b.code === 'OTHER_SHOP')?.message ?? null : null
  // Câu MST hiện riêng (ngắn, chỉ việc cho thu ngân); vẫn tính là lý do chặn.
  const shownBlockers = taxInvoice ? blockers.filter((b) => b.code !== 'TAX_INVOICE') : blockers
  const blocked = blockers.length > 0 || taxInvoice !== null
  // Server báo null = cửa hàng chưa khai kho hàng trả lại (máy chủ cũ không gửi trường này → không khoá).
  const noBadWarehouse = info.data?.badWarehouse === null
  const approvalOk = !needApproval || approved !== null
  const canRequest = needApproval && !blocked && (!pendingReq || pendingReq.status === 'rejected')
  const reqLabel = crossNeed ? 'trả / đổi khác shop' : 'trả quá hạn'
  // [2026-12-25 Võ Hoàng] G8 — đơn gốc WP (shop bán độc lập): người duyệt là người được giao ở trang "Duyệt trả / đổi" của shop (đóng góp)
  const approver = (info.data as { source?: string } | undefined)?.source === 'wp-local' ? 'người được giao duyệt (trang Duyệt trả / đổi)' : 'kế toán trưởng'
  const [requesting, setRequesting] = useState(false)

  const pickedLines = () => picked.map((l) => ({ lineId: l.lineId, qty: effQty(l.lineId), condition: condOf(l.lineId) }))

  function draftFor(refund: string): ReturnDraft {
    return {
      id: ids.id,
      orderId,
      lines: pickedLines(),
      refundMethod: refund,
      reason: reasonText,
      ...(note.trim() ? { note: note.trim() } : {}),
      ...(approved ? { approvalId: approved.id } : {}),
    }
  }

  async function sendRequest() {
    if (!canRequest) return
    if (!picked.length) return void toast.error('Chọn hàng khách trả.')
    if (!reason.trim()) return void toast.error('Nhập lý do trả.')
    setRequesting(true)
    try {
      const body: ReturnApprovalDraft = {
        id: uuidv7(), orderId, lines: pickedLines(), refundMethod, reason: reason.trim(), ...(note.trim() ? { note: note.trim() } : {}),
      }
      await request<ReturnApprovalRequest>('/pos/return-approvals', { method: 'POST', body, idempotencyKey: uuidv7() })
      toast.success(`Đã gửi yêu cầu ${reqLabel} — chờ ${approver} duyệt.`)
      await info.refetch()
    } catch (e) {
      toast.error(e instanceof ApiError ? (returnErrorMessage(e.code, e.details) ?? e.message) : 'Không gửi được yêu cầu, thử lại.')
    } finally {
      setRequesting(false)
    }
  }

  async function exchange() {
    if (blocked) return
    if (!picked.length) return void toast.error('Chọn hàng khách trả.')
    if (!reasonText) return void toast.error('Nhập lý do đổi.')
    if (!approvalOk) return void toast.error(`Cần duyệt: gửi yêu cầu ${reqLabel}, chờ ${approver} duyệt.`)
    // Giỏ phải nạp xong trước khi mở hoá đơn đổi hàng — không thì giỏ đã lưu nạp sau đè mất hoá đơn này.
    await hydrateCart()
    useCart.getState().startExchange({ returnDraft: draftFor('doi_tru'), credit: total, orderCode: info.data?.order.code ?? '' })
    onClose()
    // Về bán hàng: màn Đơn / Hoàn đang là tab trên màn bán → sang tab Bán hàng; mở riêng → về màn bán.
    backToSale()
    toast.message(`Đổi hàng: chọn hàng mới; tiền hàng trả ${formatVnd(total)}đ được trừ khi thanh toán.`)
  }

  async function submit() {
    if (blocked) return
    if (!picked.length) return void toast.error('Chọn số lượng cần hoàn.')
    if (!reasonText) return void toast.error('Nhập lý do hoàn.')
    if (!approvalOk) return void toast.error(`Cần duyệt: gửi yêu cầu ${reqLabel}, chờ ${approver} duyệt.`)
    setSending(true)
    try {
      const body = draftFor(refundMethod)
      const { data } = await request<ReturnOrder>('/pos/returns', { method: 'POST', body, idempotencyKey: ids.key })
      toast.success(`Đã hoàn ${data.code}: trả khách ${formatVnd(data.refundTotal)}đ`)
      // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D10): hàng trả trả lại vào hạn mức số lượng → tải lại 'promo-limits' (đóng góp).
      for (const key of [['orders'], ['returns'], ['stock'], ['shift'], ['dashboard'], ['promo-limits']]) void queryClient.invalidateQueries({ queryKey: key })
      onDone?.(data)
      onClose()
    } catch (e) {
      const nameOf = (sku: string) => lines.find((l) => l.sku === sku)?.name ?? sku
      toast.error(e instanceof ApiError ? (returnErrorMessage(e.code, e.details, nameOf) ?? e.message) : 'Không gửi được phiếu hoàn, thử lại.')
    } finally {
      setSending(false)
    }
  }

  return (
    <>
      <DialogHeader>
        <DialogTitle>Hoàn hàng đơn {info.data?.order.code}</DialogTitle>
        <DialogDescription>
          {info.data ? `${info.data.order.customer.id ? info.data.order.customer.name : 'Khách lẻ'} · đã trả ${formatVnd(info.data.order.total)}đ` : 'Đang tải…'}
          {info.data?.order.branch && info.data.order.branch.code !== boot.data?.branch.code ? ` · đơn bán ở ${info.data.order.branch.name}` : ''}
          {/* [2026-11-30 09:55 AM Võ Hoàng] NT-BH-073: đơn giao Không thành — trả hàng không tính hạn trả (máy chủ báo delivery.noDeadline). */}
          {info.data && (info.data as { delivery?: { noDeadline?: boolean } | null }).delivery?.noDeadline
            ? ' · giao không thành — trả không tính hạn'
            : info.data ? ` · hạn đổi trả ${info.data.deadline.split('-').reverse().join('/')}` : ''}
        </DialogDescription>
      </DialogHeader>
      {taxInvoice && (
        <p role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm font-medium text-destructive">
          {taxInvoiceNotice(taxInvoice.taxCode)}
        </p>
      )}
      {shownBlockers.map((b) => (
        <p key={b.code} role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">
          {b.message}
        </p>
      ))}
      {crossNotice && (
        <p role="alert" className="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">
          {crossNotice}
        </p>
      )}
      {needApproval && !blocked && <ApprovalStatus request={pendingReq} approved={approved} label={reqLabel} approver={approver} onRefresh={() => void info.refetch()} />}
      {info.data?.warnings.map((w) => (
        <p key={w} role="note" className="rounded-md bg-warning/20 px-3 py-2 text-sm">
          {w}
        </p>
      ))}
      <Table className="text-dense">
        <TableHeader>
          <TableRow>
            <TableHead>Hàng</TableHead>
            <TableHead className="text-right">Đã bán</TableHead>
            <TableHead className="text-right">Đã hoàn</TableHead>
            <TableHead className="w-24 text-right">Hoàn lần này</TableHead>
            <TableHead className="w-36">Tình trạng</TableHead>
            <TableHead className="text-right">Tiền hoàn</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {lines.map((l) => (
            <TableRow key={l.lineId}>
              <TableCell className="whitespace-normal">
                {l.isGift && (
                  <Badge variant="secondary" className="mr-1">
                    Quà
                  </Badge>
                )}
                {l.name}
                <div className="text-xs text-muted-foreground">
                  {l.sku} · {l.unitName}
                </div>
              </TableCell>
              <TableCell className="text-right">{formatQty(l.soldQty)}</TableCell>
              <TableCell className="text-right">{formatQty(l.returnedQty)}</TableCell>
              <TableCell>
                {l.loyaltyGift ? (
                  <span className="block text-right text-xs text-muted-foreground">Không trả được (quà đổi điểm)</span>
                ) : l.returnableQty > 0 ? (
                  approved ? (
                    <span className="block text-right" aria-label={`Hoàn ${l.sku}`}>{effQty(l.lineId)}</span>
                  ) : (
                    <NumberCell
                      aria-label={`Hoàn ${l.sku}`}
                      value={need.has(l.lineId) ? effQty(l.lineId) : qty[l.lineId]}
                      placeholder="0"
                      // [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: dòng bán số lẻ thì trả được số lẻ (tối đa 3 chữ số) (đóng góp)
                      decimals={Number.isInteger(l.soldQty) && Number.isInteger(l.returnableQty) ? 0 : QTY_DECIMALS}
                      onCommit={(v) => setQty((q) => ({ ...q, [l.lineId]: Math.min(Math.max(v ?? 0, 0), l.returnableQty) }))}
                    />
                  )
                ) : (
                  <span className="block text-right text-muted-foreground">Hết</span>
                )}
              </TableCell>
              <TableCell>
                {!l.loyaltyGift && l.returnableQty > 0 && (
                  <Select
                    aria-label={`Tình trạng ${l.sku}`}
                    className="w-full"
                    value={condOf(l.lineId)}
                    disabled={blocked || approved !== null}
                    onChange={(e) => setCond((c) => ({ ...c, [l.lineId]: e.target.value as ReturnCondition }))}
                  >
                    <option value="good">{CONDITION_LABEL.good}</option>
                    <option value="bad" disabled={noBadWarehouse}>
                      {CONDITION_LABEL.bad}
                      {noBadWarehouse ? ' (shop chưa có kho hàng lỗi)' : ''}
                    </option>
                  </Select>
                )}
              </TableCell>
              <TableCell className="text-right">
                {formatVnd(refundFor(l, effQty(l.lineId)))}
                {need.has(l.lineId) && <div className="text-xs text-warning-foreground">quà trả theo</div>}
              </TableCell>
            </TableRow>
          ))}
        </TableBody>
      </Table>
      <div className="grid gap-2 sm:grid-cols-3">
        <label className="text-sm">
          Hoàn bằng
          <Select aria-label="Hoàn bằng" className="mt-1 w-full" value={refundMethod} onChange={(e) => setMethod(e.target.value)}>
            {methods.map((m) => (
              <option key={m.code} value={m.code}>
                {m.name}
              </option>
            ))}
          </Select>
        </label>
        <label className="text-sm">
          Lý do
          <Input aria-label="Lý do hoàn" className="mt-1" value={reason || approved?.reason || ''} onChange={(e) => setReason(e.target.value)} placeholder="Hàng lỗi, khách đổi ý…" />
        </label>
        <label className="text-sm">
          Ghi chú
          <Input aria-label="Ghi chú hoàn" className="mt-1" value={note} onChange={(e) => setNote(e.target.value)} />
        </label>
      </div>
      <DialogFooter className="items-center">
        <span className="mr-auto text-base font-semibold">Trả khách: {formatVnd(total)}đ</span>
        <Button variant="outline" onClick={onClose}>
          Đóng
        </Button>
        {needApproval && !approvalOk ? (
          canRequest && (
            <Button disabled={requesting || !picked.length} onClick={() => void sendRequest()}>
              {requesting && <Loader2 className="animate-spin" />} Gửi yêu cầu {reqLabel}
            </Button>
          )
        ) : (
          <>
            <Button variant="outline" disabled={sending || !picked.length || blocked} onClick={() => void exchange()}>
              Đổi hàng
            </Button>
            <Button disabled={sending || !picked.length || blocked} onClick={() => void submit()}>
              {sending && <Loader2 className="animate-spin" />} Xác nhận hoàn
            </Button>
          </>
        )}
      </DialogFooter>
    </>
  )
}

/** Trạng thái yêu cầu trả quá hạn (NT-BH-030) / trả, đổi khác shop (NT-BH-070): chưa gửi / chờ duyệt / đã duyệt / bị từ chối kèm lý do. */
function ApprovalStatus({ request, approved, label, approver = 'kế toán trưởng', onRefresh }: { request: ReturnApprovalRequest | null; approved: ReturnApprovalRequest | null; label: string; approver?: string; onRefresh: () => void }) {
  if (approved) {
    return (
      <p role="status" className="rounded-md bg-success/15 px-3 py-2 text-sm">
        Đã duyệt {label}{approved.decidedByName ? ` — ${approved.decidedByName}` : ''}{approved.decisionNote ? ` (${approved.decisionNote})` : ''}. Hoàn tất phiếu đúng các dòng đã duyệt.
      </p>
    )
  }
  if (request?.status === 'pending') {
    return (
      <div role="status" className="flex items-center gap-2 rounded-md bg-warning/20 px-3 py-2 text-sm">
        <span className="mr-auto">Đã gửi yêu cầu {label} — chờ {approver} duyệt. Chưa duyệt thì không hoàn tất được phiếu.</span>
        <Button size="sm" variant="outline" onClick={onRefresh}>
          Kiểm tra lại
        </Button>
      </div>
    )
  }
  return (
    <div className="grid gap-1 rounded-md bg-warning/20 px-3 py-2 text-sm">
      {request?.status === 'rejected' && (
        <p role="alert" className="font-medium text-destructive">
          Yêu cầu {label} bị từ chối{request.rejectReason ? `: ${request.rejectReason}` : ''}{request.decidedByName ? ` (${request.decidedByName})` : ''}.
        </p>
      )}
      <p>
        {label === 'trả quá hạn' ? 'Quá hạn đổi trả' : 'Shop này không nhận trả / đổi hàng shop khác'}: chọn hàng, ghi lý do rồi bấm "Gửi yêu cầu {label}" — {approver}
        duyệt xong mới hoàn / đổi được.
      </p>
    </div>
  )
}
