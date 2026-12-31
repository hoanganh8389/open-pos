import { useMemo, useState } from 'react'
import { toast } from 'sonner'
import { findSaleUnit, formatQty, formatVnd, lineAmounts, qtyDecimalsOf } from '@tgs/pos-core'
import { useStock } from '@/api/hooks'
import { useFeatures, useManualPromo } from '@/application/useBootstrap'
import { StockOthersDialog, type StockOthersTarget } from '@/features/stock/StockOthersDialog'
import type { ManualDiscount } from '@/api/types'
import { NumberCell } from '@/shared/ui/NumberCell'
import { PosIconButton, PosSelect, PosTable, PosTableEmptyCell, PosTableWrap } from '@/shared/ui/pos'
import { isManualGiftKey, type PricedTab } from '@/features/promotions/pricing'
import { heldQtyBySku, isLocked, qtyForUnit, type CartLine } from '@/features/cart/cartLogic'
import { useActiveTab, useCart } from '@/features/cart/store'
import { STOCK_HINT, zSuffix, zUnits } from '@/features/cart/stockZ'
import { ReasonDialog } from './ReasonDialog'

// Bảng hàng giống màn POS cũ (#pos-compact-cart-table, 13 cột: STT · Mã hàng · Tên hàng · SL · ĐVT · Đơn giá · SL tồn · Thuế(%) ·
// CK(%) · CK(VNĐ) · Thành tiền · HSD · Ghi chú) + dòng Tổng hợp ở chân (#pos-compact-cart-footer-table). Thao tác trên
// dòng: sửa SL (− / gõ / +), đổi ĐVT, chiết khấu % hoặc tiền, xoá dòng; tiền giảm khuyến mại (Core) ghi "KM −x" trước tên,
// quà ghi "TẶNG". Cột thuế hiện thuế suất đã khai (giá POS đã gồm VAT); mã chưa khai thuế ghi "chưa khai".

const n = (v: number) => formatVnd(v)

// [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (đóng góp): người kế toán chọn (bootstrap manualPromo) gõ được CK(%) / CK(VNĐ) — mỗi lần giảm bắt lý do; người khác thấy
// ô chỉ đọc kèm chú thích. Hạ quà chương trình dưới mức bắt lý do (không cần quyền); nâng lại đủ mức thì bỏ lý do. Quà ngoài CTKM: dòng 0đ
// có nhãn QUÀ TAY + lý do, sửa SL / xoá được.
const NO_MANUAL_TITLE = 'Tài khoản này chưa được kế toán chọn giảm tay (BH18 thẻ Kiểm soát) — chỉ giảm theo chương trình khuyến mại'
type PendingDiscount = { line: CartLine; discount: ManualDiscount }
type PendingGift = { key: string; name: string; qty: number; entitled: number; reason?: string }
const COLS = ['stt', 'sku', 'name', 'qty', 'unit', 'price', 'stock', 'tax', 'discount_percent', 'discount_value', 'total', 'expiry', 'note'] as const

export function LegacyCartTable({ priced }: { priced?: PricedTab }) {
  const tab = useActiveTab()
  const { setQty, setUnit, removeLine, setGiftQty, setDiscount, setManualGiftQty, removeManualGift } = useCart()
  const manualPromo = useManualPromo()
  // NT-BH-106: BH17 bật "Xem tồn cửa hàng cùng chi nhánh / vùng" → bấm SL tồn mở hộp tồn các cửa hàng cùng vùng.
  const { stockOthers, decimalQty } = useFeatures()
  const [othersOf, setOthersOf] = useState<StockOthersTarget | null>(null)
  const [pendingDiscount, setPendingDiscount] = useState<PendingDiscount | null>(null)
  const [pendingGift, setPendingGift] = useState<PendingGift | null>(null)
  const tabs = useCart((s) => s.tabs)
  const held = useMemo(() => heldQtyBySku({ tabs, activeId: tab.id }, tab.id), [tabs, tab.id])
  const stock = useStock([...new Set(tab.lines.map((l) => l.product.sku))])
  const levelOf = (sku: string) => stock.data?.find((s) => s.sku === sku)
  const availableOf = (sku: string) => levelOf(sku)?.available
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
            <span className="pos-cart-tag pos-cart-tag--sale" title={l.manualDiscount ? `Giảm tay ${n(lineDiscount)} — lý do: ${l.manualReason ?? ''}` : `Đang giảm ${n(lineDiscount)} cho dòng này`}>
              {l.manualDiscount ? 'GIẢM TAY' : 'KM'} −{n(lineDiscount)}
            </span>
          )}
          <span>{l.product.name}</span>
        </td>
        <td data-cell-key="qty" className="pos-compact-qty-cell">
          <div className="pos-compact-qty-control">
            <PosIconButton
              variant="qty-step"
              aria-label={`Bớt 1 · ${l.product.sku}`}
              disabled={locked || l.qty <= 1}
              onClick={() => setQty(l.lineId, l.qty - 1)}
            >
              −
            </PosIconButton>
            {/* [2026-12-24 Võ Hoàng] NGHIEM-THU — NT-DM-033: ĐVT cho bán số lẻ (BH17 ⑦ bật + tích ở DM15) gõ tới 3 chữ số lẻ; còn lại số nguyên như cũ (đóng góp) */}
            <NumberCell
              plain
              className="pos-compact-qty-display"
              disabled={locked}
              aria-label={`Số lượng ${l.product.sku}`}
              value={l.qty}
              decimals={qtyDecimalsOf(findSaleUnit(l.product.units, l.unit, l.ratio), decimalQty)}
              onCommit={(v) => v !== undefined && setQty(l.lineId, v)}
            />
            <PosIconButton
              variant="qty-step"
              aria-label={`Thêm 1 · ${l.product.sku}`}
              disabled={locked}
              onClick={() => setQty(l.lineId, Math.round((l.qty + 1) * 1000) / 1000)}
            >
              +
            </PosIconButton>
          </div>
        </td>
        <td data-cell-key="unit" className="pos-compact-unit-cell">
          <div className="pos-compact-unit-wrap">
            <PosSelect
              variant="cell"
              aria-label={`ĐVT ${l.product.sku}`}
              disabled={locked || l.product.units.length <= 1}
              value={l.unit}
              onChange={(e) => {
                // NT-DM-033: đổi sang ĐVT không bán số lẻ mà số lượng đang lẻ → báo số lượng mới
                const next = findSaleUnit(l.product.units, e.target.value)
                const q = next ? qtyForUnit(l.qty, next) : l.qty
                if (next && q !== l.qty) toast.info(`Đổi sang ${next.unit}: số lượng ${formatQty(l.qty)} → ${formatQty(q)}`)
                setUnit(l.lineId, e.target.value)
              }}
            >
              {(l.product.units.length ? l.product.units : [{ unit: l.unit, ratio: 1 }]).map((u) => (
                <option key={u.unit} value={u.unit}>
                  {u.unit}
                </option>
              ))}
            </PosSelect>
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
          {canSell === undefined ? <span>…</span> : stockOthers ? (
            <button type="button" className={`underline decoration-dotted ${l.qty > canSell ? 'text-red-600 font-semibold' : ''}`} title="Xem tồn cửa hàng cùng vùng"
              onClick={() => setOthersOf({ sku: l.product.sku, name: l.product.name, unit: l.product.unitName })}>{canSell}</button>
          ) : <span className={l.qty > canSell ? 'text-red-600 font-semibold' : undefined}>{canSell}</span>}
          {/* NT-BH-122: tồn trên là tồn có hoá đơn; phần không hoá đơn hiện nhỏ bên cạnh */}
          {zUnits(levelOf(l.product.sku), l.ratio) > 0 && <small className="pos-stock-z" title="Tồn không hoá đơn — chỉ dùng cho quà Z, hàng bán phải có hoá đơn đầu vào">{zSuffix(levelOf(l.product.sku), l.ratio)}</small>}
          {otherBase > 0 && <span className="pos-stock-held">(−{otherBase})</span>}
        </td>
        {/* [2026-11-28 09:20 PM Võ Hoàng] Hiện thuế suất đã khai (giá đã gồm thuế) — thử giao diện 28/11 thấy cột trống khó đối chiếu (đóng góp) */}
        <td data-cell-key="tax">
          {l.product.taxRate === null ? (
            <span className="pos-cart-tax-missing" title="Chưa khai thuế suất trong danh mục — không ra đơn được">
              Thiếu
            </span>
          ) : (
            <span title="Thuế suất GTGT — giá bán đã gồm thuế">{l.product.taxRate}%</span>
          )}
        </td>
        {/* NT-BH-022 (17/11/2026): thu ngân không giảm tay. NT-BH-087: người được kế toán chọn gõ được, bắt lý do. */}
        {manualPromo && !locked ? (
          <>
            <td data-cell-key="discount_percent" title={l.manualReason ? `Giảm tay — lý do: ${l.manualReason}` : 'Giảm tay theo % (bắt nhập lý do); để trống = bỏ giảm tay'}>
              <NumberCell
                plain
                format="percent"
                className="pos-compact-qty-display"
                aria-label={`Chiết khấu % ${l.product.sku}`}
                value={l.manualDiscount?.kind === 'percent' ? l.manualDiscount.value : undefined}
                placeholder={!l.manualDiscount && lineDiscount > 0 && a.gross + lineDiscount > 0 ? `${Math.round((lineDiscount / (a.gross + lineDiscount)) * 1000) / 10}%` : ''}
                onCommit={(v) => askDiscount(l, v === undefined || v <= 0 ? undefined : { kind: 'percent', value: v })}
              />
            </td>
            <td data-cell-key="discount_value" title={l.manualReason ? `Giảm tay — lý do: ${l.manualReason}` : 'Giảm tay theo tiền (bắt nhập lý do); để trống = bỏ giảm tay'}>
              <NumberCell
                plain
                format="money"
                className="pos-compact-qty-display"
                aria-label={`Chiết khấu tiền ${l.product.sku}`}
                value={l.manualDiscount ? lineDiscount : undefined}
                placeholder={!l.manualDiscount && lineDiscount > 0 ? n(lineDiscount) : ''}
                onCommit={(v) => askDiscount(l, v === undefined || v <= 0 ? undefined : { kind: 'amount', value: v })}
              />
            </td>
          </>
        ) : (
          <>
            <td data-cell-key="discount_percent" title={NO_MANUAL_TITLE}>
              {lineDiscount > 0 && a.gross + lineDiscount > 0 ? <span>{Math.round((lineDiscount / (a.gross + lineDiscount)) * 1000) / 10}%</span> : null}
            </td>
            <td data-cell-key="discount_value" title={NO_MANUAL_TITLE}>
              {lineDiscount > 0 ? <span aria-label={`Chiết khấu tiền ${l.product.sku}`}>{n(lineDiscount)}</span> : null}
            </td>
          </>
        )}
        <td data-cell-key="total">
          <span>{n(a.gross)}</span>
        </td>
        <td data-cell-key="expiry">—</td>
        <td data-cell-key="note" className="text-left">
          <div className="flex items-center justify-between gap-2">
            <span className="truncate" />
            {!locked && (
              <PosIconButton
                variant="row-remove"
                aria-label={`Xoá dòng ${l.product.sku}`}
                title="Xóa dòng"
                onClick={() => removeLine(l.lineId)}
              >
                ×
              </PosIconButton>
            )}
          </div>
        </td>
      </tr>
    )
  })

  const gifts = giftLines.map((g) => {
    const gift = g.gift!
    if (isManualGiftKey(gift.key)) return manualGiftRow(g)
    const lowerReason = tab.giftReason?.[gift.key]
    const note =
      g.qty < gift.entitled && lowerReason
        ? `Đã hạ ${g.qty}/${gift.entitled} — ${lowerReason}`
        : // [2026-12-04 02:51 PM Võ Hoàng] NT-BH-088 (D6): hết hạn mức chương trình, máy tự hạ quà (đóng góp).
          gift.limitCut
          ? `Hết hạn mức chương trình, còn tặng ${g.qty}/${gift.entitled}`
          : gift.cut === 'stock'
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
          {/* Quà khuyến mãi (không phải quà "món rẻ nhất" / quà đổi điểm) hạ được số lượng; không vượt mức chương trình.
              NT-BH-087: cả quà chương trình Core (core:…); hạ dưới mức thì bắt lý do. */}
          {(gift.promotionId > 0 || gift.key.startsWith('core:')) && !gift.sourceLineId ? (
            <div className="pos-compact-qty-control">
              <NumberCell
                plain
                className="pos-compact-qty-display"
                disabled={locked}
                aria-label={`Số lượng quà ${g.sku}`}
                value={g.qty}
                onCommit={(v) => askGiftQty(gift.key, g.name, Math.min(Math.max(0, v ?? 0), gift.entitled), gift.entitled)}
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

  function askDiscount(l: CartLine, discount: ManualDiscount | undefined) {
    if (!discount) return l.manualDiscount ? setDiscount(l.lineId, undefined) : undefined
    if (discount.kind === 'percent' && discount.value > 100) return void toast.error('Chiết khấu % tối đa 100.')
    if (discount.kind === 'amount' && discount.value > l.unitPrice * l.qty) return void toast.error(`Chiết khấu không vượt tiền dòng (${n(l.unitPrice * l.qty)}).`)
    setPendingDiscount({ line: l, discount })
  }
  function askGiftQty(key: string, name: string, qty: number, entitled: number) {
    // Nâng lại đủ mức chương trình: bỏ lý do. Hạ dưới mức: hỏi lý do trước rồi mới đổi số.
    if (qty >= entitled) return setGiftQty(tab.id, key, entitled, null)
    setPendingGift({ key, name, qty, entitled, ...(tab.giftReason?.[key] ? { reason: tab.giftReason[key] } : {}) })
  }
  function manualGiftRow(g: NonNullable<PricedTab['lines'][number]>) {
    const lineId = g.lineId
    return (
      <tr key={g.lineId} className="pos-line-gift">
        <td data-cell-key="stt" />
        <td data-cell-key="sku">
          <span>{g.sku}</span>
        </td>
        <td data-cell-key="name" className="text-left">
          <span className="pos-cart-tag pos-cart-tag--gift" title={`Quà ngoài CTKM — lý do: ${g.manualReason ?? ''}`}>
            QUÀ TAY
          </span>
          <span>{g.name}</span>
        </td>
        <td data-cell-key="qty" className="pos-compact-qty-cell">
          <div className="pos-compact-qty-control">
            <NumberCell
              plain
              className="pos-compact-qty-display"
              disabled={locked}
              aria-label={`Số lượng quà ngoài CTKM ${g.sku}`}
              value={g.qty}
              onCommit={(v) => v !== undefined && v > 0 && setManualGiftQty(tab.id, lineId, v)}
            />
          </div>
        </td>
        <td data-cell-key="unit">{g.unitName}</td>
        <td data-cell-key="price" title={g.listPrice ? `Giá niêm yết ${n(g.listPrice)} — quà tặng 0đ` : 'Quà tặng 0đ'}>
          <span className="pos-cart-free">0</span>
        </td>
        <td data-cell-key="stock" />
        <td data-cell-key="tax" />
        <td data-cell-key="discount_percent" />
        <td data-cell-key="discount_value" />
        <td data-cell-key="total">0</td>
        <td data-cell-key="expiry">—</td>
        <td data-cell-key="note" className="text-left">
          <div className="flex items-center justify-between gap-2">
            <span className="truncate" title={`Lý do: ${g.manualReason ?? ''}`}>
              Lý do: {g.manualReason}
            </span>
            {!locked && (
              <PosIconButton variant="row-remove" aria-label={`Xoá quà ngoài CTKM ${g.sku}`} title="Xóa quà" onClick={() => removeManualGift(tab.id, lineId)}>
                ×
              </PosIconButton>
            )}
          </div>
        </td>
      </tr>
    )
  }

  const total = priced?.totals.total ?? 0
  return (
    <>
      <StockOthersDialog target={othersOf} onClose={() => setOthersOf(null)} />
      <ReasonDialog
        open={pendingDiscount !== null}
        title={pendingDiscount ? `Giảm tay: ${pendingDiscount.line.product.name}` : ''}
        description={
          pendingDiscount &&
          (pendingDiscount.discount.kind === 'percent'
            ? `Giảm ${pendingDiscount.discount.value}% ngoài chương trình khuyến mại.`
            : `Giảm ${n(pendingDiscount.discount.value)}đ ngoài chương trình khuyến mại.`)
        }
        confirmLabel="Giảm"
        {...(pendingDiscount?.line.manualReason ? { initial: pendingDiscount.line.manualReason } : {})}
        onCancel={() => setPendingDiscount(null)}
        onConfirm={(reason) => {
          if (pendingDiscount) setDiscount(pendingDiscount.line.lineId, pendingDiscount.discount, reason)
          setPendingDiscount(null)
        }}
      />
      <ReasonDialog
        open={pendingGift !== null}
        title={pendingGift ? `Hạ quà: ${pendingGift.name}` : ''}
        description={pendingGift && `Tặng ${pendingGift.qty}/${pendingGift.entitled} (chương trình cho ${pendingGift.entitled}). Kế toán thấy đơn tặng thiếu kèm lý do này.`}
        confirmLabel="Hạ quà"
        {...(pendingGift?.reason ? { initial: pendingGift.reason } : {})}
        onCancel={() => setPendingGift(null)}
        onConfirm={(reason) => {
          if (pendingGift) setGiftQty(tab.id, pendingGift.key, pendingGift.qty, reason)
          setPendingGift(null)
        }}
      />
      <PosTableWrap>
        <PosTable id="pos-compact-cart-table">
          <thead>
            <tr>
              {/* [2026-12-17 Võ Hoàng] "SL tồn" → "Tồn kho bán": màn bán chỉ trừ / hiện tồn kho bán; Sổ kho, Báo cáo tồn kho hiện
                  từng kho (kho bán + kho khuyến mại) nên tổng ở đó có thể lớn hơn — ghi rõ để thu ngân khỏi tưởng lệch (đóng góp) */}
              {['STT', 'Mã hàng', 'Tên hàng', 'SL', 'ĐVT', 'Đơn giá', 'Tồn kho bán', 'VAT', 'CK(%)', 'CK(VNĐ)', 'Thành tiền', 'HSD', 'Ghi chú'].map((h, i) => (
                <th key={h} data-column-key={COLS[i]} title={COLS[i] === 'stock' ? STOCK_HINT : undefined}>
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
          {tab.lines.length === 0 && !tab.manualGifts?.length && (
            <tfoot>
              <tr className="pos-compact-table__empty-row">
                <PosTableEmptyCell colSpan={13}>Chưa có sản phẩm trong hóa đơn.</PosTableEmptyCell>
              </tr>
            </tfoot>
          )}
        </PosTable>
      </PosTableWrap>
      <PosTableWrap variant="footer">
        <PosTable id="pos-compact-cart-footer-table" variant="footer" aria-label="Tổng hợp">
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
        </PosTable>
      </PosTableWrap>
    </>
  )
}
