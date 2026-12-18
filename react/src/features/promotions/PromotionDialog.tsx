import { useState, type KeyboardEvent } from 'react'
import { ArrowRightLeft, Search, X } from 'lucide-react'
import { toast } from 'sonner'
import { toggleRow } from '@tgs/pos-core'
import { useBootstrap } from '@/application/useBootstrap'
import type { Product } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { isLocked, type InvoiceTab } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { cn } from '@/lib/utils'
import { GiftTransferDialog } from './GiftTransferDialog'
import type { GiftTransferTarget } from './giftTransfer'
import { filterRows, giftShortQty, money, pendingCount, toggleExcluded, typeLabel, type PromoTableRow } from './promoTable'
import { usePromoTableRows } from './usePromoTableRows'
import type { TabPromotionState } from './usePromotions'

// Hộp "Chọn quà tặng / giá khuyến mãi trước khi thanh toán" — như modal khuyến mãi của POS cũ (pos-layout-tailwind.php, pos-ui.js):
// ô đếm, ô lọc mã / tên, bảng 10 cột, bấm cả dòng để tick, dải báo kết quả lần tick vừa rồi (+ "Chọn lại"), còn mục chưa hoàn tất
// thì chưa cho thanh toán, Enter = tiến hành thanh toán. Máy nối kế toán: tick theo chương trình, Core tính lại (bên tính tiền cuối cùng).

type Notice = { action: 'applied' | 'removed' | 'blocked'; title: string; detail: string; undoKey?: string }

const KIND_TAG: Record<string, string> = {
  gift: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
  lowest: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
  discount: 'bg-orange-100 text-orange-800 dark:bg-orange-950 dark:text-orange-200',
  off: 'bg-muted text-muted-foreground',
}

export function PromotionDialog({
  open,
  onOpenChange,
  tab,
  promos,
  products,
  onProceed,
  onOpenExtras,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  tab: InvoiceTab
  promos: TabPromotionState
  products: readonly Product[] | undefined
  /** Tiến hành thanh toán (nút hoặc Enter). */
  onProceed: () => void
  /** Mở khung mã giảm giá / điểm thành viên. */
  onOpenExtras?: () => void
}) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)_auto] sm:max-w-6xl">
        <DialogHeader>
          <DialogTitle>Chọn quà tặng / giá khuyến mãi</DialogTitle>
          <DialogDescription>Kiểm tra khuyến mãi trước khi thanh toán</DialogDescription>
        </DialogHeader>
        {/* Nội dung chỉ dựng khi hộp mở: mỗi lần mở là xem từ đầu (bỏ từ khoá lọc, dải báo cũ) như POS cũ. */}
        <PromotionTable tab={tab} promos={promos} products={products} onProceed={onProceed} onClose={() => onOpenChange(false)} {...(onOpenExtras ? { onOpenExtras } : {})} />
      </DialogContent>
    </Dialog>
  )
}

function PromotionTable({
  tab,
  promos,
  products,
  onProceed,
  onClose,
  onOpenExtras,
}: {
  tab: InvoiceTab
  promos: TabPromotionState
  products: readonly Product[] | undefined
  onProceed: () => void
  onClose: () => void
  onOpenExtras?: () => void
}) {
  const setPromotions = useCart((s) => s.setPromotions)
  const [keyword, setKeyword] = useState('')
  const [notice, setNotice] = useState<Notice | null>(null)
  // Enter vừa dùng để mở hộp không được bấm luôn "Tiến hành thanh toán" (blockEnterFor của POS cũ).
  const [openedAt] = useState(() => Date.now())
  const rows = usePromoTableRows(tab, promos, products)
  // [2026-12-09 Võ Hoàng] chốt 09/12 đợt 2 mục 10 (TGS + Ớt Chuông): mặc định ẩn chương trình KHÔNG ÁP, chỉ hiện chương trình áp được
  // cho hoá đơn; bấm "Xem N chương trình không áp" để tra vì sao không áp (đóng góp)
  const [showSkipped, setShowSkipped] = useState(false)
  const visible = filterRows(showSkipped ? rows : rows.filter((r) => r.kind !== 'skipped'), keyword)
  const pending = pendingCount(rows)
  const real = rows.filter((r) => r.kind !== 'skipped')
  const skippedCount = rows.length - real.length
  const locked = isLocked(tab)
  const promo = tab.promo ?? { selected: {}, coupons: [], cartSig: '' }
  const canProceed = !locked && tab.lines.length > 0 && !promos.loading && pending === 0
  // [2026-11-25 Võ Hoàng] Quà HẾT TỒN / thiếu ở kho quà (KKM) của shop: nút "Chuyển sang kho quà" lập phiếu chuyển kho từ kho bán (đóng góp).
  const boot = useBootstrap().data
  const giftPlace = boot?.warehouses?.gift && boot.warehouses.sale ? { branchCode: boot.branch.code, saleWarehouse: boot.warehouses.sale, giftWarehouse: boot.warehouses.gift } : null
  const [transfer, setTransfer] = useState<GiftTransferTarget | null>(null)

  function toggleKey(key: string, row: PromoTableRow | undefined) {
    if (promos.core) {
      const excluded = toggleExcluded(promos.core.excluded, key)
      const removed = excluded.includes(key)
      setPromotions(tab.id, { ...promo, coreExcluded: excluded })
      const name = row?.programName ?? key
      setNotice(
        removed
          ? { action: 'removed', title: `Đã bỏ chương trình ${key}`, detail: `${name}. Kế toán tính lại khuyến mãi không có chương trình này.`, undoKey: key }
          : { action: 'applied', title: `Đã chọn chương trình ${key}`, detail: `${name}. Kế toán đang tính lại khuyến mãi.` },
      )
      return
    }
    const outcome = promos.outcome
    if (!outcome) return
    const res = toggleRow(key, outcome.selected, outcome.rows)
    if (res.blocked) return
    // Giữ nguyên cartSig: thu ngân vừa bỏ tick thì máy không tự tick lại (như POS cũ).
    setPromotions(tab.id, { ...promo, selected: { ...res.selected } })
    const on = !!res.selected[key]
    const what = row ? `${row.programName} — ${row.kind === 'discount' ? `giảm giá ${row.sku}` : `quà ${row.name}`}` : key
    setNotice(on ? { action: 'applied', title: 'Đã áp khuyến mãi', detail: what } : { action: 'removed', title: 'Đã bỏ khuyến mãi', detail: what, undoKey: key })
  }

  function onRow(row: PromoTableRow) {
    if (locked) return toast.warning('Hoá đơn đang chờ máy chủ xác nhận — không sửa khuyến mãi được.')
    if (row.lockReason) return setNotice({ action: 'blocked', title: 'Không chọn được dòng này', detail: row.lockReason })
    toggleKey(row.toggleKey, row)
  }

  function proceed() {
    if (!canProceed) return
    onClose()
    onProceed()
  }

  function onKeyDown(e: KeyboardEvent<HTMLDivElement>) {
    if (e.key !== 'Enter' || e.repeat) return
    // Nút đang có con trỏ (Chọn lại, Đóng…) thì Enter bấm nút đó. Ô lọc: lọc ngay khi gõ nên Enter = đi tiếp (như POS cũ).
    if (e.target instanceof HTMLButtonElement) return
    e.preventDefault()
    if (Date.now() - openedAt < 500) return
    proceed()
  }

  return (
    <>
      <div className="min-h-0 space-y-3 overflow-y-auto" onKeyDown={onKeyDown}>
        <div className="flex flex-wrap items-center gap-2" aria-label="Tóm tắt khuyến mãi">
          <Badge variant="outline">
            <strong>{real.length}</strong> dòng khuyến mãi
          </Badge>
          <Badge variant="outline">
            <strong>{real.filter((r) => r.selected).length}</strong> đã chọn
          </Badge>
          {pending > 0 && (
            <Badge variant="destructive">
              <strong>{pending}</strong> mục chưa hoàn tất
            </Badge>
          )}
          {skippedCount > 0 && (
            <Button size="xs" variant="outline" onClick={() => setShowSkipped((v) => !v)} aria-pressed={showSkipped}>
              {showSkipped ? `Ẩn ${skippedCount} chương trình không áp` : `Xem ${skippedCount} chương trình không áp`}
            </Button>
          )}
          {keyword.trim() && (
            <Badge variant="secondary">
              Đang lọc: <strong>{visible.length}</strong> dòng
            </Badge>
          )}
          {promos.loading && <Badge variant="secondary">Đang cập nhật tồn &amp; chương trình…</Badge>}
        </div>

        {/* Kết quả cú tick vừa rồi đặt ngay đầu hộp (toast ở góc bị chính hộp che — ghi chú của POS cũ). */}
        {notice && (
          <div
            role="status"
            className={cn(
              'flex items-start gap-2 rounded-lg border p-2',
              notice.action === 'applied' && 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-100',
              notice.action === 'removed' && 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100',
              notice.action === 'blocked' && 'border-destructive/40 bg-destructive/10 text-destructive',
            )}
          >
            <span aria-hidden className="font-bold">{notice.action === 'applied' ? '✓' : '!'}</span>
            <div className="min-w-0 flex-1">
              <div className="font-semibold">{notice.title}</div>
              <div className="text-xs opacity-90">{notice.detail}</div>
            </div>
            {notice.undoKey && (
              <Button size="xs" variant="outline" onClick={() => toggleKey(notice.undoKey!, rows.find((r) => r.toggleKey === notice.undoKey))}>
                Chọn lại
              </Button>
            )}
            <Button size="icon-xs" variant="ghost" aria-label="Bỏ qua" onClick={() => setNotice(null)}>
              <X />
            </Button>
          </div>
        )}

        <div className="relative">
          <Search className="pointer-events-none absolute top-1/2 left-2 size-4 -translate-y-1/2 text-muted-foreground" />
          <Input aria-label="Lọc khuyến mãi" autoFocus placeholder="Lọc theo mã hàng hoặc tên hàng..." value={keyword} onChange={(e) => setKeyword(e.target.value)} className="pl-8" />
          {keyword && (
            <Button size="icon-xs" variant="ghost" aria-label="Xoá bộ lọc" className="absolute top-1/2 right-1 -translate-y-1/2" onClick={() => setKeyword('')}>
              <X />
            </Button>
          )}
        </div>

        <div className="overflow-x-auto rounded-lg border">
          <Table aria-label="Dòng khuyến mãi">
            <TableHeader>
              <TableRow>
                <TableHead className="w-12 text-center">Chọn</TableHead>
                <TableHead>Loại</TableHead>
                <TableHead>Mã hàng</TableHead>
                <TableHead>Tên hàng</TableHead>
                <TableHead>ĐVT</TableHead>
                <TableHead className="text-right">SL tặng</TableHead>
                <TableHead className="text-right">SL tồn</TableHead>
                <TableHead className="text-right">Giá bán lẻ</TableHead>
                <TableHead className="text-right">Giá KM</TableHead>
                <TableHead className="text-right">Đã chọn</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {visible.map((r) => {
                const off = r.outOfStock || r.kind === 'skipped'
                return (
                  <TableRow
                    key={r.rowKey}
                    data-selected={r.selected || undefined}
                    title={r.lockReason || undefined}
                    className={cn('cursor-pointer', r.selected && 'bg-primary/5', r.lockReason && 'cursor-not-allowed opacity-60')}
                    onClick={() => onRow(r)}
                  >
                    <TableCell className="text-center">
                      {/* Bấm cả dòng cũng tick (ô tick nhỏ giữa bảng dài dễ bấm trượt — POS cũ). */}
                      <input
                        type="checkbox"
                        className="size-4 accent-primary"
                        checked={r.selected}
                        disabled={locked || (!!r.lockReason && !r.selected)}
                        aria-label={`Chọn ${r.programName} — ${r.name}`}
                        onClick={(e) => e.stopPropagation()}
                        onChange={() => onRow(r)}
                      />
                    </TableCell>
                    <TableCell>
                      <span className={cn('inline-block rounded px-1.5 py-0.5 text-xs font-bold whitespace-nowrap', KIND_TAG[off ? 'off' : r.kind])}>{typeLabel(r)}</span>
                    </TableCell>
                    <TableCell className="font-mono text-xs">{r.sku}</TableCell>
                    <TableCell className="max-w-80 whitespace-normal">
                      <div>{r.name}</div>
                      {r.note && <div className={cn('text-xs', r.kind === 'skipped' ? 'text-destructive' : 'text-muted-foreground')}>{r.note}</div>}
                      {giftPlace && giftShortQty(r) > 0 && (
                        <Button
                          size="xs"
                          variant="outline"
                          className="mt-1"
                          aria-label={`Chuyển sang kho quà ${r.sku}`}
                          onClick={(e) => {
                            e.stopPropagation()
                            setTransfer({ sku: r.sku, name: r.name, unitName: r.unitName, missing: giftShortQty(r) })
                          }}
                        >
                          <ArrowRightLeft /> Chuyển sang kho quà
                        </Button>
                      )}
                    </TableCell>
                    <TableCell>{r.unitName}</TableCell>
                    <TableCell className="text-right">{r.giftQty ?? ''}</TableCell>
                    <TableCell className={cn('text-right', r.outOfStock && 'font-semibold text-destructive')}>{r.stock ?? ''}</TableCell>
                    <TableCell className="text-right">
                      {r.kind === 'gift' ? <span className="font-semibold text-emerald-700 dark:text-emerald-300">0đ</span> : <span className={cn(r.promoPrice !== null && r.listPrice !== null && r.promoPrice < r.listPrice && 'text-muted-foreground line-through')}>{money(r.listPrice)}</span>}
                    </TableCell>
                    <TableCell className="text-right">{money(r.promoPrice)}</TableCell>
                    <TableCell className="text-right">{r.kind === 'skipped' || r.kind === 'lowest' ? '' : r.selectedQty}</TableCell>
                  </TableRow>
                )
              })}
              {real.length === 0 && !showSkipped && (
                <TableRow>
                  <TableCell colSpan={10} className="py-6 text-center text-muted-foreground">
                    {promos.loading ? 'Đang tải chương trình…' : 'Không có lựa chọn khuyến mãi cần xác nhận.'}
                  </TableCell>
                </TableRow>
              )}
              {/* Có khuyến mãi nhưng lọc không khớp: báo khác hẳn trường hợp trên, kẻo tưởng đơn hết khuyến mãi. */}
              {(showSkipped ? rows : real).length > 0 && visible.length === 0 && (
                <TableRow>
                  <TableCell colSpan={10} className="py-6 text-center text-muted-foreground">
                    Không có dòng nào khớp "<strong>{keyword}</strong>".{' '}
                    <Button size="xs" variant="link" onClick={() => setKeyword('')}>
                      Xoá bộ lọc
                    </Button>
                  </TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </div>

        {pending > 0 && (
          <p role="alert" className="rounded-lg border border-amber-300 bg-amber-50 p-2 text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">
            Cần chọn đủ quà (mỗi nhóm "chọn 1 trong" một quà; quà hết tồn thì bỏ chương trình) thì mới cho thanh toán.
          </p>
        )}
      </div>
      <DialogFooter className="items-center sm:justify-between">
        <span className="hidden items-center gap-2 text-sm sm:flex">
          <kbd className="rounded-md bg-orange-500 px-2 py-0.5 font-sans font-bold text-white">Enter</kbd>
          để tiến hành thanh toán
        </span>
        <div className="flex flex-wrap gap-2">
          {onOpenExtras && (
            <Button variant="outline" onClick={onOpenExtras}>
              Mã giảm giá · điểm
            </Button>
          )}
          <Button className="bg-orange-500 text-white hover:bg-orange-600" disabled={!canProceed} onClick={proceed}>
            Tiến hành thanh toán
          </Button>
          <Button variant="outline" onClick={onClose}>
            Đóng
          </Button>
        </div>
      </DialogFooter>
      {/* Ngoài khối bắt Enter của hộp khuyến mãi: Enter trong hộp chuyển kho không được bấm "Tiến hành thanh toán". */}
      {giftPlace && <GiftTransferDialog target={transfer} place={giftPlace} onOpenChange={(o) => !o && setTransfer(null)} />}
    </>
  )
}
