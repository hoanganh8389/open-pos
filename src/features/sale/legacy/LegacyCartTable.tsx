import { useMemo } from 'react'
import { formatVnd, lineAmounts } from '@tgs/pos-core'
import { useStock } from '@/api/hooks'
import { NumberCell } from '@/shared/ui/NumberCell'
import type { PricedTab } from '@/features/promotions/pricing'
import { heldQtyBySku, isLocked } from '@/features/cart/cartLogic'
import { useActiveTab, useCart } from '@/features/cart/store'

// Bảng hàng giống màn POS cũ (#pos-compact-cart-table, 13 cột: STT · Mã hàng · Tên hàng · SL · ĐVT · Đơn giá · SL tồn · Thuế(%) ·
// CK(%) · CK(VNĐ) · Thành tiền · HSD · Ghi chú) + dòng Tổng hợp ở chân (#pos-compact-cart-footer-table). Logic như bảng của màn mới
// (CartGrid): sửa SL (− / gõ / +), đổi ĐVT, chiết khấu % hoặc tiền, xoá dòng; tiền giảm khuyến mại (Core) ghi "KM −x" trước tên,
// quà ghi "TẶNG". Cột thuế để trống khi mã đã khai thuế (giá POS đã gồm VAT) — chỉ hiện "chưa khai" như màn cũ.

const n = (v: number) => formatVnd(v)
const COLS = ['stt', 'sku', 'name', 'qty', 'unit', 'price', 'stock', 'tax', 'discount_percent', 'discount_value', 'total', 'expiry', 'note'] as const

export function LegacyCartTable({ priced }: { priced?: PricedTab }) {
  const tab = useActiveTab()
  const { setQty, setUnit, setDiscount, removeLine, setGiftQty } = useCart()
  const tabs = useCart((s) => s.tabs)
  const held = useMemo(() => heldQtyBySku({ tabs, activeId: tab.id }, tab.id), [tabs, tab.id])
  const stock = useStock([...new Set(tab.lines.map((l) => l.product.sku))])
  const availableOf = (sku: string) => stock.data?.find((s) => s.sku === sku)?.available
  const locked = isLocked(tab)

  // Tiền từng dòng (đã áp khuyến mãi) tính trước, để dòng tổng hợp cộng được trước khi vẽ.
  const computed = tab.lines.map((l) => {
    const p = priced?.lines.find((x) => x.lineId === l.lineId && !x.gift)
    const promo = (p?.promoDiscount ?? 0) + (p?.voucherDiscount ?? 0)
    const chargedQty = priced ? (p?.qty ?? 0) : l.qty
    const discount = l.manualDiscount ?? (promo > 0 ? { kind: 'amount' as const, value: promo } : undefined)
    const a = lineAmounts({
      unitPrice: l.unitPrice,
      qty: chargedQty,
      manualDiscount: discount,
      taxRate: l.product.taxRate,
    })
    return {
      l,
      chargedQty,
      a,
      lineDiscount: Math.max(0, Math.round(l.unitPrice * l.qty) - a.gross),
    }
  })
  const giftLines = (priced?.lines ?? []).filter((g) => g.gift)
  const qtyTotal = computed.reduce((t, c) => t + c.l.qty, 0) + giftLines.reduce((t, g) => t + g.qty, 0)
  const discountTotal = computed.reduce((t, c) => t + c.lineDiscount, 0)
  const rows = computed.map(({ l, chargedQty, a, lineDiscount }, i) => {
    const d = l.manualDiscount
    const available = availableOf(l.product.sku)
    // Tồn theo đơn vị nhỏ nhất, quy về ĐVT của dòng; các hoá đơn khác đang giữ thì trừ ra (như màn cũ ghi "(−x)").
    const otherBase = held.get(l.product.sku) ?? 0
    const canSell = available === undefined ? undefined : Math.max(Math.floor((available - otherBase) / l.ratio), 0)
    const gifted = l.qty - chargedQty
    return (
      <tr key={l.lineId} className={canSell !== undefined && l.qty > canSell ? 'pos-line-out' : undefined}>
        <td data-cell-key="stt">
          <span className="pos-compact-cell-badge">
            <span>{i + 1}</span>
          </span>
        </td>
        <td data-cell-key="sku">
          <span>{l.product.sku}</span>
        </td>
        <td data-cell-key="name" className="text-left">
          {gifted > 0 && (
            <span className="pos-cart-tag pos-cart-tag--gift" title={`Được tặng ${gifted} ${l.unit}`}>
              TẶNG
            </span>
          )}
          {lineDiscount > 0 && (
            <span className="pos-cart-tag pos-cart-tag--sale" title={`Đang giảm ${n(lineDiscount)} cho dòng này`}>
              KM −{n(lineDiscount)}
            </span>
          )}
          <span>{l.product.name}</span>
        </td>
        <td data-cell-key="qty" className="pos-compact-qty-cell">
          <div className="pos-compact-qty-control">
            <button
              type="button"
              className="pos-compact-qty-step"
              aria-label={`Bớt 1 · ${l.product.sku}`}
              disabled={locked || l.qty <= 1}
              onClick={() => setQty(l.lineId, l.qty - 1)}
            >
              −
            </button>
            <NumberCell
              plain
              className="pos-compact-qty-display"
              disabled={locked}
              aria-label={`Số lượng ${l.product.sku}`}
              value={l.qty}
              onCommit={(v) => v !== undefined && setQty(l.lineId, v)}
            />
            <button
              type="button"
              className="pos-compact-qty-step"
              aria-label={`Thêm 1 · ${l.product.sku}`}
              disabled={locked}
              onClick={() => setQty(l.lineId, l.qty + 1)}
            >
              +
            </button>
          </div>
        </td>
        <td data-cell-key="unit" className="pos-compact-unit-cell">
          <div className="pos-compact-unit-wrap">
            <select
              className="pos-compact-editable-select"
              aria-label={`ĐVT ${l.product.sku}`}
              disabled={locked || l.product.units.length <= 1}
              value={l.unit}
              onChange={(e) => setUnit(l.lineId, e.target.value)}
            >
              {(l.product.units.length ? l.product.units : [{ unit: l.unit, ratio: 1 }]).map((u) => (
                <option key={u.unit} value={u.unit}>
                  {u.unit}
                </option>
              ))}
            </select>
            {l.product.units.length > 1 && !locked && (
              <span className="pos-compact-edit-cue" aria-hidden="true">
                ▼
              </span>
            )}
          </div>
        </td>
        <td data-cell-key="price">
          {l.unitPrice > 0 ? (
            <span>{n(l.unitPrice)}</span>
          ) : (
            <span className="pos-cart-tax-missing" title="ĐVT này chưa khai giá trong bảng giá — đang bán giá 0">
              0 · chưa khai giá
            </span>
          )}
        </td>
        <td data-cell-key="stock" title={otherBase > 0 ? `Các hoá đơn khác đang giữ ${otherBase} ${l.product.unitName}` : undefined}>
          {canSell === undefined ? <span>…</span> : <span className={l.qty > canSell ? 'text-red-600 font-semibold' : undefined}>{canSell}</span>}
          {otherBase > 0 && <span className="pos-stock-held">(−{otherBase})</span>}
        </td>
        <td data-cell-key="tax">
          {l.product.taxRate === null && (
            <span className="pos-cart-tax-missing" title="Mã hàng này chưa khai thuế suất trong danh mục — không ra đơn được">
              chưa khai
            </span>
          )}
        </td>
        <td data-cell-key="discount_percent" className="pos-manual-discount-cell" title="Nhập chiết khấu % của dòng">
          <NumberCell
            plain
            className="pos-manual-discount-input"
            disabled={locked}
            aria-label={`Chiết khấu % ${l.product.sku}`}
            format="percent"
            value={d?.kind === 'percent' ? d.value : undefined}
            onCommit={(v) => setDiscount(l.lineId, v ? { kind: 'percent', value: v } : undefined)}
          />
        </td>
        <td data-cell-key="discount_value" className="pos-manual-discount-cell" title="Nhập tổng tiền chiết khấu của dòng">
          <NumberCell
            plain
            className="pos-manual-discount-input"
            disabled={locked}
            aria-label={`Chiết khấu tiền ${l.product.sku}`}
            format="money"
            value={d?.kind === 'amount' ? d.value : lineDiscount > 0 && !d ? lineDiscount : undefined}
            onCommit={(v) => setDiscount(l.lineId, v ? { kind: 'amount', value: v } : undefined)}
          />
        </td>
        <td data-cell-key="total">
          <span>{n(a.gross)}</span>
        </td>
        <td data-cell-key="expiry">—</td>
        <td data-cell-key="note" className="text-left">
          <div className="flex items-center justify-between gap-2">
            <span className="truncate" />
            {!locked && (
              <button
                type="button"
                className="pos-compact-row-remove"
                aria-label={`Xoá dòng ${l.product.sku}`}
                title="Xóa dòng"
                onClick={() => removeLine(l.lineId)}
              >
                ×
              </button>
            )}
          </div>
        </td>
      </tr>
    )
  })

  const gifts = giftLines.map((g) => {
    const gift = g.gift!
    const note =
      gift.cut === 'stock'
        ? `Tồn quà chỉ đủ ${g.qty}/${gift.entitled}`
        : gift.cut === 'pool'
          ? `Kho quà chung còn ${g.qty}/${gift.entitled}`
          : gift.manual !== undefined && gift.manual < gift.entitled
            ? `Đã hạ ${g.qty}/${gift.entitled}`
            : gift.promoName
    return (
      <tr key={g.lineId} className="pos-line-gift">
        <td data-cell-key="stt" />
        <td data-cell-key="sku">
          <span>{g.sku}</span>
        </td>
        <td data-cell-key="name" className="text-left">
          <span className="pos-cart-tag pos-cart-tag--gift" title="Hàng tặng, đơn giá 0đ">
            TẶNG
          </span>
          <span>{g.name}</span>
        </td>
        <td data-cell-key="qty" className="pos-compact-qty-cell">
          {/* Quà khuyến mãi (không phải quà "món rẻ nhất" / quà đổi điểm) hạ được số lượng; không vượt mức chương trình. */}
          {gift.promotionId > 0 && !gift.sourceLineId ? (
            <div className="pos-compact-qty-control">
              <NumberCell
                plain
                className="pos-compact-qty-display"
                disabled={locked}
                aria-label={`Số lượng quà ${g.sku}`}
                value={g.qty}
                onCommit={(v) => setGiftQty(tab.id, gift.key, Math.min(Math.max(0, v ?? 0), gift.entitled))}
              />
            </div>
          ) : (
            <span>{g.qty}</span>
          )}
          {gift.entitled > 0 && <div className="pos-compact-qty-max">tối đa {gift.entitled}</div>}
        </td>
        <td data-cell-key="unit">{g.unitName}</td>
        <td data-cell-key="price">
          <span className="pos-cart-free">0</span>
        </td>
        <td data-cell-key="stock" />
        <td data-cell-key="tax" />
        <td data-cell-key="discount_percent" />
        <td data-cell-key="discount_value" />
        <td data-cell-key="total">0</td>
        <td data-cell-key="expiry">—</td>
        <td data-cell-key="note" className="text-left">
          <span className="truncate" title={note}>
            {note}
          </span>
        </td>
      </tr>
    )
  })

  const total = priced?.totals.total ?? 0
  return (
    <>
      <div className="pos-compact-table-wrap">
        <table id="pos-compact-cart-table" className="pos-compact-table">
          <thead>
            <tr>
              {['STT', 'Mã hàng', 'Tên hàng', 'SL', 'ĐVT', 'Đơn giá', 'SL tồn', 'Thuế(%)', 'CK(%)', 'CK(VNĐ)', 'Thành tiền', 'HSD', 'Ghi chú'].map((h, i) => (
                <th key={h} data-column-key={COLS[i]}>
                  {h}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {rows}
            {gifts}
          </tbody>
          {/* Dòng "chưa có hàng" ở tfoot: tbody chỉ chứa dòng hàng (đếm dòng = đếm hàng). */}
          {tab.lines.length === 0 && (
            <tfoot>
              <tr className="pos-compact-table__empty-row">
                <td colSpan={13} className="pos-compact-table__empty">
                  Chưa có sản phẩm trong hóa đơn.
                </td>
              </tr>
            </tfoot>
          )}
        </table>
      </div>
      <div className="pos-compact-table-footer-wrap">
        <table id="pos-compact-cart-footer-table" className="pos-compact-table pos-compact-table--footer" aria-label="Tổng hợp">
          <colgroup>
            {COLS.map((c) => (
              <col key={c} data-footer-col={c} />
            ))}
          </colgroup>
          <tfoot>
            <tr>
              <td />
              <td className="text-left pos-compact-footer-summary">
                <span className="font-semibold">Mã hàng: </span>
                <span className="font-semibold">{tab.lines.length}</span>
              </td>
              <td />
              <td className="pos-compact-footer-summary">
                <span className="font-semibold">{qtyTotal}</span>
              </td>
              <td />
              <td />
              <td />
              <td />
              <td />
              <td className="pos-compact-footer-discount">{n(discountTotal)}</td>
              <td className="font-semibold">{n(total)}</td>
              <td colSpan={2} />
            </tr>
          </tfoot>
        </table>
      </div>
    </>
  )
}
