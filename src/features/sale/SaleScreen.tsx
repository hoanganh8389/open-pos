import { useEffect, useEffectEvent, useMemo, useRef, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Loader2, RefreshCw } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { KETOAN_MODULE, api } from '@/api/client'
import { useBootstrap } from '@/api/hooks'
import type { Order, StockLevel } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { CartGrid } from '@/features/cart/CartGrid'
import { InvoiceTabs } from '@/features/cart/InvoiceTabs'
import { activeTab, isLocked, toCartProduct } from '@/features/cart/cartLogic'
import { hydrateCart, useActiveTab, useCart } from '@/features/cart/store'
import { addBlockReason } from '@/features/cart/stockGuard'
import { ProductSearch } from '@/features/catalog/ProductSearch'
import { useCatalog } from '@/features/catalog/useCatalog'
import { CustomerPicker } from '@/features/customer/CustomerPicker'
import { LoyaltyPanel } from '@/features/loyalty/LoyaltyPanel'
import { useTabLoyalty } from '@/features/loyalty/useTabLoyalty'
import { addRewardGifts } from '@/features/promotions/pricing'
import { PromotionPanel } from '@/features/promotions/PromotionPanel'
import { useTabPromotions } from '@/features/promotions/usePromotions'
import { CashDialog } from '@/features/checkout/CashDialog'
import { QrDialog } from '@/features/checkout/QrDialog'
import { EinvoiceDialog } from '@/features/einvoice/EinvoiceDialog'
import { SplitDialog } from '@/features/checkout/SplitDialog'
import { ResultDialog } from '@/features/checkout/ResultDialog'
import { VerifyDialog } from '@/features/checkout/VerifyDialog'
import { verifyCart, type CartIssue } from '@/features/checkout/verifyCart'
import { useCheckout } from '@/features/checkout/useCheckout'
import { printReceipt } from '@/features/receipt/printReceipt'
import { buildReceipt, buildZReceipt } from '@/core/receipt'
import { ORDERS_ARE_FAKE } from '@/app/env'

// Màn bán hàng mới (docs 07 §2 features/sale). Bố cục theo màn cũ để thu ngân quen tay:
// trên = tìm hàng + thông tin phiếu; giữa = tab hoá đơn + giỏ; phải = khách, tổng tiền, thanh toán.
// Phím: F2 về ô tìm hàng, F4 tìm khách, F7 QR chuyển khoản, F8 thanh toán nhiều hình thức, F9 thanh toán tiền mặt.

export default function SaleScreen() {
  const boot = useBootstrap()
  const searchRef = useRef<HTMLInputElement>(null)
  const customerRef = useRef<HTMLInputElement>(null)
  const ready = useCart((s) => s.ready)
  const addProduct = useCart((s) => s.addProduct)
  const setSaleSource = useCart((s) => s.setSaleSource)
  const queryClient = useQueryClient()
  // Tồn mới nhất máy đã biết (ô tìm / bảng hàng tải về, làm mới 30 giây): kiểm thêm vượt tồn không phải hỏi mạng.
  const cachedAvailable = (sku: string) => {
    let best: { at: number; available: number } | undefined
    for (const q of queryClient.getQueryCache().findAll({ queryKey: ['stock'] })) {
      const hit = (q.state.data as StockLevel[] | undefined)?.find((x) => x.sku === sku)
      if (hit && (!best || q.state.dataUpdatedAt > best.at)) best = { at: q.state.dataUpdatedAt, available: hit.available }
    }
    return best?.available
  }
  const tab = useActiveTab()
  const locked = isLocked(tab)
  const nameOf = (sku: string) => tab.lines.find((l) => l.product.sku === sku)?.product.name ?? sku
  const checkout = useCheckout(nameOf)
  const [payOpen, setPayOpen] = useState<'cash' | 'split' | null>(null)
  const [einvoiceOrder, setEinvoiceOrder] = useState<Order | null>(null)
  const [verifying, setVerifying] = useState(false)
  const [issues, setIssues] = useState<{ changes: CartIssue[]; blockers: CartIssue[] }>({ changes: [], blockers: [] })

  useEffect(() => {
    void hydrateCart(() => toast.warning('Trình duyệt không cho lưu giỏ hàng: tải lại trang sẽ mất giỏ.'))
  }, [])

  // Danh mục mới (phiên bản đổi / sau PRICE_CHANGED): áp giá mới vào giỏ để lần thanh toán sau khớp server.
  const catalog = useCatalog()
  const catalogBySku = useMemo(() => new Map((catalog.data?.items ?? []).map((p) => [p.sku, p])), [catalog.data])
  const syncCatalog = useCart((s) => s.syncCatalog)
  // Khuyến mãi tính ngay trên máy (D14); tổng tiền, dựng đơn đều đọc hoá đơn đã áp khuyến mãi.
  const promos = useTabPromotions(tab, catalog.data?.items)
  // Điểm thành viên: quà đổi điểm là dòng quà giá 0, không đổi tổng tiền.
  const loyalty = useTabLoyalty(tab, promos.priced)
  const priced = useMemo(
    () =>
      addRewardGifts(
        promos.priced,
        tab.id,
        loyalty.selected.filter((r) => r.rewardType === 'product').map((r) => ({ index: r.index, sku: r.sku, name: r.productName, qty: r.quantity })),
        (sku) => catalogBySku.get(sku),
      ),
    [promos.priced, tab.id, loyalty.selected, catalogBySku],
  )
  const totals = priced.totals
  // Đổi hàng (#22): tiền hàng trả trừ vào đơn; khách trả phần chênh.
  const credit = tab.exchange?.credit ?? 0
  const payTotal = Math.max(0, totals.total - credit)
  useEffect(() => {
    if (!ready || !catalog.data) return
    const repriced = syncCatalog(catalogBySku)
    if (repriced.length) toast.info(`Đã cập nhật giá mới cho ${repriced.length} mã trong giỏ: ${repriced.join(', ')}`)
  }, [ready, catalog.data, catalogBySku, syncCatalog])

  // Lỗi nghiệp vụ: báo một lần rồi thôi (giỏ đã mở khoá để sửa). Lỗi chưa rõ kết quả: hiện ở thanh "Gửi lại".
  useEffect(() => {
    if (checkout.failure?.kind === 'rejected') {
      toast.error(checkout.failure.message, { description: checkout.failure.code })
      checkout.clearFailure()
    }
  }, [checkout])

  async function openPayment(mode: 'cash' | 'split' | 'qr' = 'cash') {
    // Đọc giỏ ngay trong store, không lấy theo lần vẽ gần nhất: quét mã rồi bấm F9 liền thì React có thể
    // chưa kịp vẽ lại, giỏ "cũ" còn trống → báo nhầm "Giỏ hàng trống" (bắt được khi chạy e2e 30/10).
    const current = activeTab(useCart.getState())
    if (isLocked(current) || checkout.sending || verifying) return
    const reason = checkout.check(current)
    if (reason) return toast.error(reason)

    // Cổng kiểm giỏ: tồn mới nhất + ĐVT / giá / thuế theo danh mục. Có gì đổi thì tự sửa, báo, chờ bấm lại.
    setVerifying(true)
    try {
      const report = await verifyCart(useCart.getState(), current, catalogBySku, (skus) =>
        api.get<StockLevel[]>('/pos/stock', { skus: skus.join(',') }),
      )
      if (report.offline) {
        toast.warning('Không kiểm được tồn & giá mới nhất (mất mạng). Vẫn cho thanh toán; máy chủ kiểm lại khi chốt đơn.')
      } else {
        useCart.getState().applyVerify(current.id, report.results)
        if (report.changes.length || report.blockers.length) {
          setIssues({ changes: report.changes, blockers: report.blockers })
          return
        }
      }
    } finally {
      setVerifying(false)
    }
    const after = checkout.check(activeTab(useCart.getState()))
    if (after) return toast.error(after)
    // QR: tạo đơn chờ chuyển khoản ngay (giữ tồn 5 phút), hộp QR mở khi máy chủ trả đơn.
    if (mode === 'qr') {
      if (activeTab(useCart.getState()).exchange) return toast.error('Đổi hàng: thanh toán phần chênh bằng tiền mặt hoặc nhiều hình thức.')
      return checkout.pay(activeTab(useCart.getState()), { mode: 'qr' }, priced)
    }
    const ex = activeTab(useCart.getState()).exchange
    if (ex && totals.total < ex.credit) return toast.error('Đổi hàng phải bằng hoặc cao hơn giá trị hàng trả.')
    setPayOpen(mode)
  }

  function removeBlocked() {
    const remove = useCart.getState().removeLine
    for (const b of issues.blockers) if (b.lineId) remove(b.lineId)
    setIssues({ changes: [], blockers: [] })
  }

  // Phím tắt luôn dùng bản mới nhất của openPayment (tab, trạng thái gửi đổi liên tục) mà không phải gắn lại listener.
  const onPayKey = useEffectEvent(openPayment)
  useEffect(() => {
    const onKey = (e: globalThis.KeyboardEvent) => {
      if (e.key === 'F2') {
        e.preventDefault()
        searchRef.current?.focus()
      } else if (e.key === 'F4') {
        e.preventDefault()
        customerRef.current?.focus()
      } else if (e.key === 'F9' || e.key === 'F8' || e.key === 'F7') {
        e.preventDefault()
        void onPayKey(e.key === 'F8' ? 'split' : e.key === 'F7' ? 'qr' : 'cash')
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  // Chia tiền dùng mọi hình thức của chi nhánh trừ ghi thu sau (công nợ, không phải tiền thu). Có phần QR thì đơn chờ
  // chuyển khoản, hộp QR mở cho phần đó (như POS cũ).
  const splitMethods = useMemo(
    () => (boot.data?.paymentMethods ?? []).filter((m) => m.kind !== 'credit' && m.kind !== 'offset'),
    [boot.data],
  )
  const nextCode = boot.data?.reservedCodes.sale[0]
  const receiptCtx = boot.data && {
    store: { name: boot.data.branch.name, address: boot.data.branch.address },
    cashier: boot.data.user.name,
    test: ORDERS_ARE_FAKE,
    methodName: (code: string) => boot.data?.paymentMethods.find((m) => m.code === code)?.name ?? code,
  }
  const receipt = checkout.result && receiptCtx ? buildReceipt(checkout.result.order, receiptCtx) : null
  // Bill Z in liền sau bill chính, cùng một lượt in (POS cũ).
  const zReceipt = checkout.result && receiptCtx ? buildZReceipt(checkout.result.order, receiptCtx) : null

  return (
    <div className="flex h-full flex-col gap-3 bg-muted/40 p-3">
      <header className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-3">
        <div className="min-w-80 flex-1">
          <ProductSearch
            ref={searchRef}
            onSelect={(p) => {
              if (locked) return toast.warning('Hoá đơn đang chờ máy chủ xác nhận, chưa thêm hàng được. Mở hoá đơn khác (+).')
              const product = toCartProduct(p)
              const blocked = addBlockReason(useCart.getState(), product, cachedAvailable(p.sku))
              if (blocked) toast.error(blocked)
              else addProduct(product)
            }}
            onNotFound={(code) => toast.error(`Không tìm thấy mã ${code}`)}
          />
        </div>
        {boot.isError ? (
          <Badge variant="destructive" title={boot.error.message}>
            {catalog.data
              ? `Không kết nối được máy chủ — đang dùng danh mục lưu trên máy (lưu lúc ${new Date(catalog.data.savedAt).toLocaleString('vi-VN')})`
              : 'Không kết nối được máy chủ — máy chưa có danh mục, cần có mạng ở lần mở đầu tiên'}
          </Badge>
        ) : boot.isPending ? (
          <Skeleton className="h-6 w-96" />
        ) : (
          boot.data && (
            <div className="flex flex-wrap items-center gap-2 text-sm">
              <Badge variant="outline">Số phiếu: {nextCode ?? (KETOAN_MODULE ? 'cấp khi lưu' : 'hết dải')}</Badge>
              <Badge variant="outline">{new Date().toLocaleDateString('vi-VN')}</Badge>
              {boot.data.openShift ? (
                <Badge variant="outline">
                  Ca mở lúc {new Date(boot.data.openShift.openedAt).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })}
                </Badge>
              ) : (
                <Badge variant="destructive" asChild>
                  <Link to="/shift">Chưa mở ca — bấm để mở ca</Link>
                </Badge>
              )}
              {catalog.data?.source === 'stale' && (
                <Badge variant="destructive" title="Không tải được danh mục mới; đang bán theo bản đã lưu trên máy">
                  Danh mục lưu lúc {new Date(catalog.data.savedAt).toLocaleString('vi-VN')}
                </Badge>
              )}
              <Badge variant="secondary">{boot.data.branch.name}</Badge>
              <Badge variant="secondary">{boot.data.user.name}</Badge>
            </div>
          )
        )}
      </header>

      <div className="flex min-h-0 flex-1 gap-3">
        <main className="flex min-w-0 flex-1 flex-col rounded-lg border bg-card">
          {ready ? (
            <>
              <InvoiceTabs />
              {locked && (
                <div role="alert" className="flex items-center gap-3 border-b bg-warning/20 px-3 py-2 text-sm">
                  {checkout.sending ? (
                    <>
                      <Loader2 className="size-4 animate-spin" /> Đang gửi đơn…
                    </>
                  ) : (
                    <>
                      <span className="flex-1">
                        <strong>Chưa rõ đơn đã tạo hay chưa</strong>
                        {checkout.failure ? ` (${checkout.failure.message})` : ''}. Bấm Gửi lại: nếu đã tạo, máy chủ trả
                        lại đúng đơn đó, không tạo trùng.
                      </span>
                      <Button size="sm" variant="outline" onClick={() => checkout.sellAttemptInFallback(tab, priced)}>
                        Bán dự phòng
                      </Button>
                      <Button size="sm" onClick={() => checkout.resend(tab)}>
                        <RefreshCw /> Gửi lại
                      </Button>
                    </>
                  )}
                </div>
              )}
              <CartGrid priced={priced} />
            </>
          ) : (
            <Skeleton className="m-3 h-40" />
          )}
        </main>

        <aside className="flex w-80 shrink-0 flex-col gap-3 rounded-lg border bg-card p-3">
          <section>
            <h2 className="text-sm font-medium text-muted-foreground">Khách hàng</h2>
            <div className="mt-1">
              <CustomerPicker ref={customerRef} />
            </div>
          </section>
          {boot.data && boot.data.saleSources.length > 0 && (
            <section className="flex items-center gap-2">
              <label htmlFor="sale-source" className="shrink-0 text-sm font-medium text-muted-foreground">
                Nguồn bán
              </label>
              <select
                id="sale-source"
                className="h-8 min-w-0 flex-1 rounded-lg border border-input bg-transparent px-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 disabled:opacity-50"
                disabled={locked}
                value={tab.saleSource ?? boot.data.saleSources[0]!.code}
                onChange={(e) => setSaleSource(tab.id, e.target.value === boot.data?.saleSources[0]?.code ? undefined : e.target.value)}
              >
                {boot.data.saleSources.map((x) => (
                  <option key={x.code} value={x.code}>
                    {x.name}
                  </option>
                ))}
              </select>
            </section>
          )}
          <LoyaltyPanel tab={tab} loyalty={loyalty} />
          <PromotionPanel tab={tab} outcome={promos.outcome} loading={promos.loading} coreApplied={promos.coreApplied} />
          <section className="mt-auto space-y-1 border-t pt-3 text-sm">
            <div className="flex justify-between">
              <span>Tiền hàng</span>
              <span>{formatVnd(totals.subtotal)}</span>
            </div>
            {promos.priced.promoDiscount > 0 && (
              <div className="flex justify-between text-success">
                <span>Khuyến mãi</span>
                <span>−{formatVnd(promos.priced.promoDiscount)}</span>
              </div>
            )}
            <div className="flex justify-between">
              <span>Thuế GTGT</span>
              <span>{formatVnd(totals.tax)}</span>
            </div>
            {tab.exchange && (
              <div role="status" className="space-y-1 rounded-md bg-warning/20 px-3 py-2" data-testid="exchange-banner">
                <div className="flex justify-between">
                  <span>Đổi hàng từ đơn {tab.exchange.orderCode}: trừ</span>
                  <span className="font-medium">−{formatVnd(credit)}</span>
                </div>
                {totals.total < credit && <p className="text-destructive">Hàng mới phải bằng hoặc cao hơn giá trị hàng trả.</p>}
                <button type="button" className="text-xs underline" onClick={() => useCart.getState().cancelExchange(tab.id)}>
                  Bỏ đổi hàng (bán thường)
                </button>
              </div>
            )}
            <div className="flex items-center justify-between rounded-md bg-primary px-3 py-2 text-primary-foreground">
              <span className="font-medium">Khách phải trả</span>
              <span className="text-xl font-semibold" data-testid="pay-total">{formatVnd(tab.exchange ? payTotal : totals.total)}</span>
            </div>
            {totals.untaxedSkus.length > 0 && (
              <p className="text-destructive">Có {totals.untaxedSkus.length} mã chưa khai thuế, chưa bán được.</p>
            )}
          </section>
          <Button size="lg" disabled={!ready || locked || tab.lines.length === 0 || verifying} onClick={() => void openPayment('cash')}>
            {verifying ? (
              <>
                <Loader2 className="animate-spin" /> Đang kiểm tra tồn…
              </>
            ) : (
              'Thanh toán tiền mặt (F9)'
            )}
          </Button>
          <Button variant="outline" disabled={!ready || locked || tab.lines.length === 0 || verifying} onClick={() => void openPayment('qr')}>
            QR chuyển khoản (F7)
          </Button>
          <Button variant="outline" disabled={!ready || locked || tab.lines.length === 0 || verifying} onClick={() => void openPayment('split')}>
            Nhiều hình thức (F8)
          </Button>
        </aside>
      </div>

      <VerifyDialog
        changes={issues.changes}
        blockers={issues.blockers}
        onClose={() => setIssues({ changes: [], blockers: [] })}
        onRemoveBlocked={removeBlocked}
      />
      <CashDialog
        open={payOpen === 'cash'}
        onOpenChange={(o) => setPayOpen(o ? 'cash' : null)}
        total={payTotal}
        onSwitchToSplit={() => setPayOpen('split')}
        onConfirm={(cashGiven) => {
          setPayOpen(null)
          checkout.pay(tab, { mode: 'cash', cashGiven }, priced)
        }}
      />
      <SplitDialog
        open={payOpen === 'split'}
        onOpenChange={(o) => setPayOpen(o ? 'split' : null)}
        total={payTotal}
        methods={splitMethods}
        onConfirm={(parts) => {
          setPayOpen(null)
          checkout.pay(tab, { mode: 'split', parts }, priced)
        }}
      />
      <EinvoiceDialog order={einvoiceOrder} onClose={() => setEinvoiceOrder(null)} />
      <QrDialog
        order={checkout.qrPending?.order ?? null}
        onPaid={checkout.qrPaid}
        onCancelled={(o) => {
          checkout.closeQr()
          toast.message(`Đã huỷ đơn ${o.code}`)
        }}
        onClose={() => {
          const code = checkout.qrPending?.order.code
          checkout.closeQr()
          toast.message(`Đơn ${code} vẫn chờ chuyển khoản. Mở lại ở màn Đơn hàng.`)
        }}
      />
      <ResultDialog
        result={checkout.result}
        receipt={receipt}
        zReceipt={zReceipt}
        onPrint={() => receipt && void printReceipt(zReceipt ? [receipt, zReceipt] : receipt)}
        onEinvoice={() => {
          const o = checkout.result?.order
          checkout.clearResult()
          if (o) setEinvoiceOrder(o)
        }}
        onClose={() => {
          checkout.clearResult()
          searchRef.current?.focus()
        }}
      />
    </div>
  )
}
