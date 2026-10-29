import { useEffect, useRef, useState } from 'react'
import { ShoppingCart } from 'lucide-react'
import { toast } from 'sonner'
import { cartTotals, formatVnd, lineAmounts } from '@tgs/pos-core'
import { useBootstrap } from '@/api/hooks'
import type { Product } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { ProductSearch } from '@/features/catalog/ProductSearch'

// Màn bán hàng mới (docs 07 §2 features/sale). Bố cục theo màn cũ để thu ngân quen tay:
// trên = tìm hàng + thông tin phiếu; giữa = giỏ; phải = khách, tổng tiền, thanh toán.
// 29/10: dòng hàng giữ tạm trong state. 30/10 thay bằng store giỏ nhiều tab (features/cart).

type Line = { product: Product; qty: number }

export default function SaleScreen() {
  const boot = useBootstrap()
  const searchRef = useRef<HTMLInputElement>(null)
  const [lines, setLines] = useState<Line[]>([])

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

  function add(product: Product) {
    setLines((prev) => {
      const found = prev.find((l) => l.product.sku === product.sku)
      return found
        ? prev.map((l) => (l === found ? { ...l, qty: l.qty + 1 } : l))
        : [...prev, { product, qty: 1 }]
    })
  }

  const totals = cartTotals(
    lines.map((l) => ({ sku: l.product.sku, unitPrice: l.product.price, qty: l.qty, taxRate: l.product.taxRate })),
  )
  const nextCode = boot.data?.reservedCodes.sale[0]

  return (
    <div className="flex h-full flex-col gap-3 bg-muted/40 p-3">
      <header className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-3">
        <div className="min-w-80 flex-1">
          <ProductSearch
            ref={searchRef}
            onSelect={add}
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
                Ca mở lúc {boot.data.openShift ? new Date(boot.data.openShift.openedAt).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }) : '—'}
              </Badge>
              <Badge variant="secondary">{boot.data.branch.name}</Badge>
              <Badge variant="secondary">{boot.data.user.name}</Badge>
            </div>
          )
        )}
      </header>

      <div className="flex min-h-0 flex-1 gap-3">
        <main className="flex min-w-0 flex-1 flex-col rounded-lg border bg-card">
          <div className="flex items-center gap-2 border-b p-2">
            <Button size="sm">Hoá đơn 1</Button>
          </div>
          {lines.length === 0 ? (
            <div className="flex flex-1 flex-col items-center justify-center gap-2 text-muted-foreground">
              <ShoppingCart className="size-12" />
              <p className="font-medium">Chưa có sản phẩm</p>
              <p className="text-sm">Quét mã vạch hoặc tìm sản phẩm (F2) để thêm vào hoá đơn.</p>
            </div>
          ) : (
            <div className="min-h-0 flex-1 overflow-auto">
              <Table className="text-dense">
                <TableHeader>
                  <TableRow>
                    <TableHead className="w-10">#</TableHead>
                    <TableHead>Mã hàng</TableHead>
                    <TableHead>Tên hàng</TableHead>
                    <TableHead className="text-right">SL</TableHead>
                    <TableHead>ĐVT</TableHead>
                    <TableHead className="text-right">Đơn giá</TableHead>
                    <TableHead className="text-right">Thuế</TableHead>
                    <TableHead className="text-right">Thành tiền</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {lines.map((l, i) => {
                    const a = lineAmounts({ unitPrice: l.product.price, qty: l.qty, taxRate: l.product.taxRate })
                    return (
                      <TableRow key={l.product.sku}>
                        <TableCell>{i + 1}</TableCell>
                        <TableCell className="font-mono">{l.product.sku}</TableCell>
                        <TableCell className="whitespace-normal">{l.product.name}</TableCell>
                        <TableCell className="text-right">{l.qty}</TableCell>
                        <TableCell>{l.product.unitName}</TableCell>
                        <TableCell className="text-right">{formatVnd(l.product.price)}</TableCell>
                        <TableCell className="text-right">
                          {l.product.taxRate === null ? <Badge variant="destructive">Chưa khai</Badge> : `${l.product.taxRate}%`}
                        </TableCell>
                        <TableCell className="text-right font-medium">{formatVnd(a.gross)}</TableCell>
                      </TableRow>
                    )
                  })}
                </TableBody>
              </Table>
            </div>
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
          </section>
          <Button size="lg" disabled title="Làm ngày 31/10">
            Thanh toán (F9)
          </Button>
        </aside>
      </div>
    </div>
  )
}
