import { useMemo } from 'react'
import { ShoppingCart, X } from 'lucide-react'
import { formatVnd, lineAmounts } from '@tgs/pos-core'
import { useStock } from '@/api/hooks'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { NumberCell } from '@/shared/ui/NumberCell'
import { heldQtyBySku, isLocked } from './cartLogic'
import { useActiveTab, useCart } from './store'

// Bảng hàng của hoá đơn đang mở: sửa SL, giảm giá theo % hoặc theo tiền (một trong hai), xoá dòng.
// Cột tồn: tồn bên giữ tồn trả về trừ số đang nằm ở các tab khác; thiếu thì báo đỏ (server vẫn kiểm lại khi chốt).

export function CartGrid() {
  const tab = useActiveTab()
  const { setQty, setDiscount, removeLine } = useCart()
  const tabs = useCart((s) => s.tabs)
  const held = useMemo(() => heldQtyBySku({ tabs, activeId: tab.id }, tab.id), [tabs, tab.id])
  const stock = useStock([...new Set(tab.lines.map((l) => l.product.sku))])
  const availableOf = (sku: string) => stock.data?.find((s) => s.sku === sku)?.available
  const locked = isLocked(tab)

  if (tab.lines.length === 0) {
    return (
      <div className="flex flex-1 flex-col items-center justify-center gap-2 text-muted-foreground">
        <ShoppingCart className="size-12" />
        <p className="font-medium">Chưa có sản phẩm</p>
        <p className="text-sm">Quét mã vạch hoặc tìm sản phẩm (F2) để thêm vào hoá đơn.</p>
      </div>
    )
  }

  return (
    <div className="min-h-0 flex-1 overflow-auto">
      <Table className="text-dense">
        <TableHeader className="sticky top-0 bg-card">
          <TableRow>
            <TableHead className="w-8">#</TableHead>
            <TableHead>Mã hàng</TableHead>
            <TableHead>Tên hàng</TableHead>
            <TableHead className="w-20 text-right">SL</TableHead>
            <TableHead>ĐVT</TableHead>
            <TableHead className="text-right">Đơn giá</TableHead>
            <TableHead className="w-16 text-right">CK %</TableHead>
            <TableHead className="w-24 text-right">CK đ</TableHead>
            <TableHead className="text-right">Thuế</TableHead>
            <TableHead className="text-right">Thành tiền</TableHead>
            <TableHead className="text-right">Tồn</TableHead>
            <TableHead className="w-8" />
          </TableRow>
        </TableHeader>
        <TableBody>
          {tab.lines.map((l, i) => {
            const a = lineAmounts({ unitPrice: l.product.price, qty: l.qty, manualDiscount: l.manualDiscount, taxRate: l.product.taxRate })
            const d = l.manualDiscount
            const available = availableOf(l.product.sku)
            const want = l.qty + (held.get(l.product.sku) ?? 0)
            return (
              <TableRow key={l.lineId}>
                <TableCell>{i + 1}</TableCell>
                <TableCell className="font-mono">{l.product.sku}</TableCell>
                <TableCell className="min-w-48 whitespace-normal">{l.product.name}</TableCell>
                <TableCell>
                  <NumberCell disabled={locked} aria-label={`Số lượng ${l.product.sku}`} value={l.qty} onCommit={(v) => v !== undefined && setQty(l.lineId, v)} />
                </TableCell>
                <TableCell>{l.product.unitName}</TableCell>
                <TableCell className="text-right">{formatVnd(l.product.price)}</TableCell>
                <TableCell>
                  <NumberCell
                    disabled={locked}
                    aria-label={`Chiết khấu % ${l.product.sku}`}
                    format="percent"
                    value={d?.kind === 'percent' ? d.value : undefined}
                    onCommit={(v) => setDiscount(l.lineId, v ? { kind: 'percent', value: v } : undefined)}
                  />
                </TableCell>
                <TableCell>
                  <NumberCell
                    disabled={locked}
                    aria-label={`Chiết khấu tiền ${l.product.sku}`}
                    format="money"
                    value={d?.kind === 'amount' ? d.value : undefined}
                    onCommit={(v) => setDiscount(l.lineId, v ? { kind: 'amount', value: v } : undefined)}
                  />
                </TableCell>
                <TableCell className="text-right">
                  {l.product.taxRate === null ? <Badge variant="destructive">Chưa khai</Badge> : `${l.product.taxRate}%`}
                </TableCell>
                <TableCell className="text-right font-medium">{formatVnd(a.gross)}</TableCell>
                <TableCell className="text-right">
                  {available === undefined ? (
                    <span className="text-muted-foreground">…</span>
                  ) : want > available ? (
                    <Badge variant="destructive" title={`Tồn ${available}, các hoá đơn đang giữ ${want - l.qty}`}>
                      Còn {Math.max(available - (want - l.qty), 0)}
                    </Badge>
                  ) : (
                    available
                  )}
                </TableCell>
                <TableCell>
                  <Button size="icon-xs" variant="ghost" disabled={locked} aria-label={`Xoá dòng ${l.product.sku}`} onClick={() => removeLine(l.lineId)}>
                    <X />
                  </Button>
                </TableCell>
              </TableRow>
            )
          })}
        </TableBody>
      </Table>
    </div>
  )
}
