// [2026-12-09 Võ Hoàng] Ớt Chuông (chốt 09/12 mục 3): bảng hàng bỏ cột SL tồn / Thuế; dấu ⓘ cạnh tên hàng — rê chuột hiện tooltip tồn shop mình
// (dòng đầu) + tồn các cửa hàng cùng vùng (khi BH17 bật "Xem tồn cửa hàng cùng chi nhánh / vùng") (đóng góp)
import { useState } from 'react'
import { createPortal } from 'react-dom'
import { useStockOthers } from '@/api/stockOthers'

type Props = {
  sku: string
  /** ĐVT nhỏ nhất (tồn của kế toán tính theo ĐVT này). */
  baseUnit: string
  /** Tồn shop mình còn bán được, quy về ĐVT của dòng (đã trừ hoá đơn khác đang giữ); undefined = đang tải. */
  canSell: number | undefined
  lineUnit: string
  /** Số các hoá đơn khác đang giữ (ĐVT nhỏ nhất). */
  held: number
  /** Dòng đang bán vượt tồn → dấu ⓘ tô đỏ. */
  over: boolean
  /** BH17 bật xem tồn cửa hàng cùng vùng. */
  others: boolean
}

export function StockHint({ sku, baseUnit, canSell, lineUnit, held, over, others }: Props) {
  const [at, setAt] = useState<{ x: number; y: number } | null>(null)
  return (
    <span
      className={`pos-stock-hint${over ? ' is-over' : ''}`}
      tabIndex={0}
      role="button"
      aria-label={`Tồn kho ${sku}`}
      onMouseEnter={(e) => {
        const r = e.currentTarget.getBoundingClientRect()
        setAt({ x: r.left, y: r.bottom + 6 })
      }}
      onMouseLeave={() => setAt(null)}
      onFocus={(e) => {
        const r = e.currentTarget.getBoundingClientRect()
        setAt({ x: r.left, y: r.bottom + 6 })
      }}
      onBlur={() => setAt(null)}
    >
      i
      {at &&
        createPortal(
          <div role="tooltip" className="pos-stock-hint__tip" style={{ left: at.x, top: at.y }}>
            <div className="pos-stock-hint__row is-mine">
              <span>Tồn tại shop</span>
              <b>
                {canSell === undefined ? '…' : `${canSell.toLocaleString('vi-VN')} ${lineUnit}`}
                {held > 0 && <small> (hoá đơn khác giữ {held} {baseUnit})</small>}
              </b>
            </div>
            {others && <OtherShops sku={sku} unit={baseUnit} />}
          </div>,
          document.body,
        )}
    </span>
  )
}

function OtherShops({ sku, unit }: { sku: string; unit: string }) {
  const q = useStockOthers(sku)
  if (q.isLoading) return <div className="pos-stock-hint__note">Đang tải tồn cửa hàng khác…</div>
  if (q.error) return <div className="pos-stock-hint__note">Không tải được tồn cửa hàng khác</div>
  const rows = (q.data?.shops ?? [])
    .map((s) => ({ code: s.branch, name: s.branchName, qty: s.stock.find((x) => x.sku === sku)?.available ?? 0 }))
    .sort((a, b) => b.qty - a.qty || a.code.localeCompare(b.code))
  if (!rows.length) return <div className="pos-stock-hint__note">Không có cửa hàng khác cùng vùng</div>
  // [2026-12-09 Võ Hoàng] chốt 09/12 đợt 2 mục 7: mỗi dòng "tên shop - mã shop", bên phải tồn + ĐVT; bỏ chữ thừa (đóng góp)
  return (
    <>
      {rows.map((r) => (
        <div key={r.code} className={`pos-stock-hint__row${r.qty > 0 ? '' : ' is-empty'}`}>
          <span>
            {r.name} - {r.code}
          </span>
          <span>
            {r.qty.toLocaleString('vi-VN')} {unit}
          </span>
        </div>
      ))}
    </>
  )
}
