import { useEffect, useRef } from 'react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { CartGrid } from '@/features/cart/CartGrid'
import { InvoiceTabs } from '@/features/cart/InvoiceTabs'
import { tabTotals, toCartProduct } from '@/features/cart/cartLogic'
import { hydrateCart, useActiveTab, useCart } from '@/features/cart/store'
import { ProductSearch } from '@/features/catalog/ProductSearch'

// Màn bán hàng mới (docs 07 §2 features/sale). Bố cục theo màn cũ để thu ngân quen tay:
// trên = tìm hàng + thông tin phiếu; giữa = tab hoá đơn + giỏ; phải = khách, tổng tiền, thanh toán.

export default function SaleScreen() {
  const boot = useBootstrap()
  const searchRef = useRef<HTMLInputElement>(null)
  const ready = useCart((s) => s.ready)
  const addProduct = useCart((s) => s.addProduct)
  const tab = useActiveTab()
  const totals = tabTotals(tab)

  useEffect(() => {
    void hydrateCart(() => toast.warning('Trình duyệt không cho lưu giỏ hàng: tải lại trang sẽ mất giỏ.'))
  }, [])

  // F2: về ô tìm hàng từ bất kỳ đâu trên màn.
  useEffect(() => {
    const onKey = (e: globalThis.KeyboardEvent) => {
      if (e.key === 'F2') {
        e.preventDefault()
        searchRef.current?.focus()
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  const nextCode = boot.data?.reservedCodes.sale[0]

  return (
    <div className="flex h-full flex-col gap-3 bg-muted/40 p-3">
      <header className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-3">
        <div className="min-w-80 flex-1">
          <ProductSearch
            ref={searchRef}
            onSelect={(p) => addProduct(toCartProduct(p))}
            onNotFound={(code) => toast.error(`Không tìm thấy mã ${code}`)}
          />
        </div>
        {boot.isPending ? (
          <Skeleton className="h-6 w-96" />
        ) : (
          boot.data && (
            <div className="flex flex-wrap items-center gap-2 text-sm">
              <Badge variant="outline">Số phiếu: {nextCode ?? 'hết dải'}</Badge>
              <Badge variant="outline">{new Date().toLocaleDateString('vi-VN')}</Badge>
              <Badge variant="outline">
                Ca mở lúc{' '}
                {boot.data.openShift
                  ? new Date(boot.data.openShift.openedAt).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
                  : '—'}
              </Badge>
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
              <CartGrid />
            </>
          ) : (
            <Skeleton className="m-3 h-40" />
          )}
        </main>

        <aside className="flex w-80 shrink-0 flex-col gap-3 rounded-lg border bg-card p-3">
          <section>
            <h2 className="text-sm font-medium text-muted-foreground">Khách hàng</h2>
            <p className="mt-1 font-medium">Khách lẻ</p>
          </section>
          <section className="mt-auto space-y-1 border-t pt-3 text-sm">
            <div className="flex justify-between">
              <span>Tiền hàng</span>
              <span>{formatVnd(totals.subtotal)}</span>
            </div>
            <div className="flex justify-between">
              <span>Thuế GTGT</span>
              <span>{formatVnd(totals.tax)}</span>
            </div>
            <div className="flex items-center justify-between rounded-md bg-primary px-3 py-2 text-primary-foreground">
              <span className="font-medium">Khách phải trả</span>
              <span className="text-xl font-semibold">{formatVnd(totals.total)}</span>
            </div>
            {totals.untaxedSkus.length > 0 && (
              <p className="text-destructive">Có {totals.untaxedSkus.length} mã chưa khai thuế, chưa bán được.</p>
            )}
          </section>
          <Button size="lg" disabled title="Làm ngày 31/10">
            Thanh toán (F9)
          </Button>
        </aside>
      </div>
    </div>
  )
}
