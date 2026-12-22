import { useDeferredValue, useMemo, useState, type KeyboardEvent, type Ref } from 'react'
import { formatVnd } from '@tgs/pos-core'
import { useStock } from '@/api/hooks'
import type { Product } from '@/api/types'
import { buildCatalogIndex, findExact, searchCatalog } from '@/features/catalog/searchCatalog'
import { useCatalog } from '@/features/catalog/useCatalog'
import { STOCK_HINT, zSuffix } from '@/features/cart/stockZ'
import { PosButton, PosInput, PosTable, PosTableEmptyCell } from '@/shared/ui/pos'

// Ô "Tìm sản phẩm" giống màn POS cũ (pos-compact-searchbox + bảng gợi ý pos-compact-search-dropdown): bảng 7 cột STT / Mã hàng /
// Tên SP / Đơn vị / Tồn / Đơn giá / Ghi chú; bấm dòng = chọn (nhiều dòng), bấm đúp = thêm ngay; nút Chọn / Chọn và thoát / Thoát.
// Máy quét / gõ đúng mã rồi Enter: thêm luôn (như màn mới, không đợi gợi ý). ↑ ↓ di chuyển, Enter thêm dòng đang trỏ, Esc đóng.

type Props = { onSelect: (product: Product) => void; onNotFound?: (code: string) => void; disabled?: boolean; ref?: Ref<HTMLInputElement> }

export function LegacyProductSearch({ onSelect, onNotFound, disabled, ref }: Props) {
  const catalog = useCatalog()
  const index = useMemo(() => buildCatalogIndex(catalog.data?.items ?? []), [catalog.data])
  const [q, setQ] = useState('')
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(0)
  const [picked, setPicked] = useState<string[]>([])
  const deferredQ = useDeferredValue(q)
  const results = useMemo(() => searchCatalog(index, deferredQ), [index, deferredQ])
  const stock = useStock(open ? results.map((p) => p.sku) : [])
  const available = (sku: string) => stock.data?.find((s) => s.sku === sku)?.available
  const levelOf = (sku: string) => stock.data?.find((s) => s.sku === sku)

  function close() {
    setQ('')
    setOpen(false)
    setActive(0)
    setPicked([])
  }
  function add(products: Product[], keepOpen: boolean) {
    for (const p of products) onSelect(p)
    if (keepOpen) setPicked([])
    else close()
  }
  const togglePick = (sku: string) => setPicked((x) => (x.includes(sku) ? x.filter((s) => s !== sku) : [...x, sku]))

  function onKeyDown(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault()
      setOpen(true)
      const step = e.key === 'ArrowDown' ? 1 : -1
      setActive((i) => (results.length ? (i + step + results.length) % results.length : 0))
    } else if (e.key === 'Enter') {
      e.preventDefault()
      // Máy quét gõ rất nhanh rồi Enter: tìm trùng mã trên chuỗi đang gõ, không đợi danh sách gợi ý.
      const exact = findExact(index, q)
      const chosen = exact ?? (open ? results[active] : undefined)
      if (chosen) add([chosen], false)
      else if (q.trim()) {
        onNotFound?.(q.trim())
        e.currentTarget.select()
      }
    } else if (e.key === 'Escape') setOpen(false)
  }

  const show = open && deferredQ.trim() !== ''
  return (
    <>
      <div className="pos-compact-searchbox">
        <PosInput
          variant="searchbox"
          ref={ref}
          type="text"
          role="combobox"
          aria-label="Tìm sản phẩm"
          aria-expanded={show}
          aria-controls="pos-legacy-search-list"
          placeholder={catalog.isPending ? 'Đang tải danh mục…' : 'SKU / barcode / tên sản phẩm'}
          autoComplete="off"
          spellCheck={false}
          disabled={disabled || catalog.isPending}
          value={q}
          onChange={(e) => {
            setQ(e.target.value)
            setOpen(true)
            setActive(0)
          }}
          onKeyDown={onKeyDown}
          onFocus={(e) => {
            e.currentTarget.select()
            if (q) setOpen(true)
          }}
          // Bấm ra ngoài thì đóng bảng (bấm trong bảng không làm mất focus — onMouseDown chặn ở dưới).
          onBlur={() => setOpen(false)}
        />
        <span className="pos-compact-searchbox__icon" title="Quét barcode bằng máy quét: gõ mã rồi Enter">
          <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 7V5a1 1 0 011-1h2m10 0h2a1 1 0 011 1v2m0 10v2a1 1 0 01-1 1h-2M7 20H5a1 1 0 01-1-1v-2m3-5h10m-10 4h10" />
          </svg>
        </span>
      </div>
      {catalog.error && <p className="pos-cart-tax-missing">{catalog.error.message}</p>}
      {show && (
        <div className="pos-compact-search-dropdown">
          <PosTable variant="search" id="pos-legacy-search-list" role="listbox" aria-label="Kết quả tìm sản phẩm">
            <colgroup>
              <col className="col-stt" />
              <col className="col-sku" />
              <col className="col-name" />
              <col className="col-unit" />
              <col className="col-stock" />
              <col className="col-price" />
              <col className="col-note" />
            </colgroup>
            <thead>
              <tr>
                <th data-search-key="stt">STT</th>
                <th data-search-key="sku">Mã hàng</th>
                <th data-search-key="name">Tên SP</th>
                <th data-search-key="unit">Đơn vị</th>
                <th data-search-key="stock" title={STOCK_HINT}>Tồn kho bán</th>
                <th data-search-key="price">Đơn giá</th>
                <th data-search-key="note">Ghi chú</th>
              </tr>
            </thead>
            <tbody>
              {results.map((p, i) => {
                const qty = available(p.sku)
                const isPicked = picked.includes(p.sku)
                return (
                  <tr
                    key={p.sku}
                    role="option"
                    aria-selected={i === active}
                    className={`pos-search-modal-row${isPicked ? ' is-selected' : ''}${i === active ? ' is-highlighted' : ''}`}
                    onMouseEnter={() => setActive(i)}
                    // Chặn mất focus ô tìm khi bấm vào bảng.
                    onMouseDown={(e) => e.preventDefault()}
                    onClick={(e) => {
                      if (e.detail > 1) return
                      togglePick(p.sku)
                    }}
                    onDoubleClick={() => add([p], false)}
                  >
                    <td data-search-key="stt">{i + 1}</td>
                    <td data-search-key="sku">{p.sku}</td>
                    <td data-search-key="name" className="text-left" title={p.name}>
                      <span>{p.name}</span>
                    </td>
                    <td data-search-key="unit">{p.unitName}</td>
                    <td data-search-key="stock" className={qty !== undefined && qty <= 0 ? 'text-red-600 font-semibold' : ''}>
                      {qty === undefined ? '…' : qty}
                      {/* NT-BH-122: phần không hoá đơn */}
                      {zSuffix(levelOf(p.sku)) && <small className="pos-stock-z" title="Tồn không hoá đơn — chỉ dùng cho quà Z">{zSuffix(levelOf(p.sku))}</small>}
                    </td>
                    <td data-search-key="price" className="text-right">
                      {formatVnd(p.price)}
                    </td>
                    <td data-search-key="note">{qty !== undefined && qty <= 0 ? 'Hết hàng' : ''}</td>
                  </tr>
                )
              })}
              {results.length === 0 && (
                <tr>
                  <PosTableEmptyCell colSpan={7}>Không tìm thấy sản phẩm phù hợp.</PosTableEmptyCell>
                </tr>
              )}
            </tbody>
          </PosTable>
          {results.length > 0 && (
            <div className="pos-compact-search-foot">
              <div className="pos-compact-search-actions">
                <PosButton
                  variant="search-primary"
                  disabled={picked.length === 0}
                  title={picked.length ? `Thêm ${picked.length} mã đã chọn, giữ bảng để chọn tiếp` : 'Bấm vào dòng để chọn trước'}
                  onMouseDown={(e) => e.preventDefault()}
                  onClick={() => add(results.filter((p) => picked.includes(p.sku)), true)}
                >
                  <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M5 13l4 4L19 7" />
                  </svg>
                  <span>Chọn</span>
                </PosButton>
                <PosButton
                  variant="search-success"
                  disabled={picked.length === 0}
                  title={picked.length ? `Thêm ${picked.length} mã đã chọn rồi đóng bảng` : 'Bấm vào dòng để chọn trước'}
                  onMouseDown={(e) => e.preventDefault()}
                  onClick={() => add(results.filter((p) => picked.includes(p.sku)), false)}
                >
                  <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" />
                  </svg>
                  <span>Chọn và thoát</span>
                </PosButton>
                <PosButton variant="search-danger" onMouseDown={(e) => e.preventDefault()} onClick={close}>
                  <svg xmlns="http://www.w3.org/2000/svg" className="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                  </svg>
                  <span>Thoát</span>
                </PosButton>
              </div>
            </div>
          )}
        </div>
      )}
    </>
  )
}
