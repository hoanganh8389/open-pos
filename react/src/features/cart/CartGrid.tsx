import { useMemo } from 'react'
import { ShoppingCart, X } from 'lucide-react'
import { formatVnd, lineAmounts } from '@tgs/pos-core'
import { useStock } from '@/api/hooks'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { NumberCell } from '@/shared/ui/NumberCell'
import type { PricedTab } from '@/features/promotions/pricing'
import { heldQtyBySku, isLocked } from './cartLogic'
import { useActiveTab, useCart } from './store'

// Bảng hàng của hoá đơn đang mở: sửa SL, đổi ĐVT bán, giảm giá theo % hoặc theo tiền (một trong hai), xoá dòng.
// Cột tồn: tồn bên giữ tồn trả về trừ số đang nằm ở các tab khác, quy theo ĐVT của dòng (19 Lốc_4, không phải 76 hộp);
// thiếu thì báo đỏ (cổng kiểm giỏ lúc thanh toán và server vẫn kiểm lại).

/** `priced`: hoá đơn sau khuyến mãi — tiền giảm KM từng dòng + dòng quà (features/promotions). */
export function CartGrid({ priced }: { priced?: PricedTab }) {
  const tab = useActiveTab()
  const { setQty, setUnit, setDiscount, removeLine, setGiftQty } = useCart()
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
            const p = priced?.lines.find((x) => x.lineId === l.lineId && !x.gift)
            const promo = (p?.promoDiscount ?? 0) + (p?.voucherDiscount ?? 0)
            const chargedQty = priced ? (p?.qty ?? 0) : l.qty
            const discount = l.manualDiscount ?? (promo > 0 ? { kind: 'amount' as const, value: promo } : undefined)
            const a = lineAmounts({ unitPrice: l.unitPrice, qty: chargedQty, manualDiscount: discount, taxRate: l.product.taxRate })
            const d = l.manualDiscount
            const available = availableOf(l.product.sku)
            // Tồn tính theo đơn vị nhỏ nhất rồi quy về ĐVT của dòng để so với chính cột SL.
            const otherBase = held.get(l.product.sku) ?? 0
            const canSell = available === undefined ? undefined : Math.max(Math.floor((available - otherBase) / l.ratio), 0)
            return (
              <TableRow key={l.lineId}>
                <TableCell>{i + 1}</TableCell>
                <TableCell className="font-mono">{l.product.sku}</TableCell>
                <TableCell className="min-w-48 whitespace-normal">{l.product.name}</TableCell>
                <TableCell>
                  <NumberCell disabled={locked} aria-label={`Số lượng ${l.product.sku}`} value={l.qty} onCommit={(v) => v !== undefined && setQty(l.lineId, v)} />
                </TableCell>
                <TableCell>
                  {l.product.units.length > 1 ? (
                    <select
                      aria-label={`ĐVT ${l.product.sku}`}
                      disabled={locked}
                      value={l.unit}
                      onChange={(e) => setUnit(l.lineId, e.target.value)}
                      className="h-7 rounded-md border border-input bg-transparent px-1.5 text-dense outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring/50 disabled:opacity-50"
                    >
                      {l.product.units.map((u) => (
                        <option key={u.unit} value={u.unit}>
                          {u.ratio > 1 ? `${u.unit} (×${u.ratio})` : u.unit}
                        </option>
                      ))}
                    </select>
                  ) : (
                    l.unit
                  )}
                </TableCell>
                <TableCell className="text-right">
                  {l.unitPrice > 0 ? formatVnd(l.unitPrice) : <Badge variant="outline" title="ĐVT này chưa khai giá trong bảng giá — đang bán giá 0">0 · chưa khai giá</Badge>}
                </TableCell>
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
                <TableCell className="text-right font-medium">
                  {formatVnd(a.gross)}
                  {promo > 0 && <div className="text-xs font-normal text-success">KM −{formatVnd(promo)}</div>}
                  {chargedQty < l.qty && <div className="text-xs font-normal text-success">Tặng {l.qty - chargedQty} {l.unit}</div>}
                </TableCell>
                <TableCell className="text-right">
                  {canSell === undefined ? (
                    <span className="text-muted-foreground">…</span>
                  ) : l.qty > canSell ? (
                    <Badge variant="destructive" title={`Tồn ${available} ${l.product.unitName}, các hoá đơn khác đang giữ ${otherBase}`}>
                      Còn {canSell}
                    </Badge>
                  ) : (
                    canSell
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
          {priced?.lines
            .filter((g) => g.gift)
            .map((g) => (
              <TableRow key={g.lineId} className="bg-success/5">
                <TableCell />
                <TableCell className="font-mono">{g.sku}</TableCell>
                <TableCell className="min-w-48 whitespace-normal">
                  <Badge variant="secondary" className="mr-1">
                    Quà
                  </Badge>
                  {g.name}
                  <div className="text-xs text-muted-foreground">{g.gift!.promoName}</div>
                </TableCell>
                <TableCell>
                  {/* Quà khuyến mãi (không phải quà "món rẻ nhất" / quà đổi điểm) hạ được số lượng; không vượt mức chương trình. */}
                  {g.gift!.promotionId > 0 && !g.gift!.sourceLineId ? (
                    <NumberCell
                      disabled={locked}
                      aria-label={`Số lượng quà ${g.sku}`}
                      value={g.qty}
                      onCommit={(v) => setGiftQty(tab.id, g.gift!.key, Math.min(Math.max(0, v ?? 0), g.gift!.entitled))}
                    />
                  ) : (
                    <div className="text-right">{g.qty}</div>
                  )}
                </TableCell>
                <TableCell>{g.unitName}</TableCell>
                <TableCell className="text-right">0</TableCell>
                <TableCell />
                <TableCell />
                <TableCell className="text-right">{g.taxRate === null ? '' : `${g.taxRate}%`}</TableCell>
                <TableCell className="text-right font-medium">0</TableCell>
                <TableCell className="text-right text-xs text-warning">
                  {g.gift!.cut === 'stock'
                    ? `Tồn quà chỉ đủ ${g.qty}/${g.gift!.entitled}`
                    : g.gift!.cut === 'pool'
                      ? `Kho quà chung còn ${g.qty}/${g.gift!.entitled}`
                      : g.gift!.manual !== undefined && g.gift!.manual < g.gift!.entitled
                        ? `Đã hạ ${g.qty}/${g.gift!.entitled}`
                        : ''}
                </TableCell>
                <TableCell />
              </TableRow>
            ))}
        </TableBody>
      </Table>
    </div>
  )
}
