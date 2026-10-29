import { useDeferredValue, useMemo, useState, type KeyboardEvent, type Ref } from 'react'
import { Search } from 'lucide-react'
import { formatVnd, unitPriceWithTax } from '@tgs/pos-core'
import { useCatalogSnapshot, useStock } from '@/api/hooks'
import type { Product } from '@/api/types'
import { Badge } from '@/components/ui/badge'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import { buildCatalogIndex, findExact, searchCatalog } from './searchCatalog'

// Ô tìm sản phẩm của màn bán hàng: gõ tên (không dấu) / SKU / quét barcode.
// ↑ ↓ chọn dòng, Enter thêm vào giỏ (trùng mã thì thêm luôn), Esc đóng.

type Props = { onSelect: (product: Product) => void; onNotFound?: (code: string) => void; ref?: Ref<HTMLInputElement> }

export function ProductSearch({ onSelect, onNotFound, ref }: Props) {
  const catalog = useCatalogSnapshot()
  const index = useMemo(() => buildCatalogIndex(catalog.data?.items ?? []), [catalog.data])
  const [q, setQ] = useState('')
  const [open, setOpen] = useState(false)
  const [active, setActive] = useState(0)
  const deferredQ = useDeferredValue(q)
  const results = useMemo(() => searchCatalog(index, deferredQ), [index, deferredQ])
  const stock = useStock(open ? results.map((p) => p.sku) : [])
  const available = (sku: string) => stock.data?.find((s) => s.sku === sku)?.available

  function choose(product: Product) {
    onSelect(product)
    setQ('')
    setOpen(false)
    setActive(0)
  }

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
      const picked = exact ?? (open ? results[active] : undefined)
      if (picked) choose(picked)
      else if (q.trim()) {
        onNotFound?.(q.trim())
        // Bôi đen mã sai: lần quét / gõ tiếp ghi đè lên, không bị dính vào sau.
        e.currentTarget.select()
      }
    } else if (e.key === 'Escape') {
      setOpen(false)
    }
  }

  return (
    <div className="relative">
      <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
      <Input
        ref={ref}
        role="combobox"
        aria-expanded={open && results.length > 0}
        aria-controls="product-search-list"
        aria-label="Tìm sản phẩm"
        className="h-10 pl-9"
        placeholder={catalog.isPending ? 'Đang tải danh mục…' : 'Tên (không dấu), SKU hoặc quét mã vạch  (F2)'}
        disabled={catalog.isPending}
        value={q}
        onChange={(e) => {
          setQ(e.target.value)
          setOpen(true)
          setActive(0)
        }}
        onKeyDown={onKeyDown}
        onFocus={() => q && setOpen(true)}
        onBlur={() => setOpen(false)}
      />
      {catalog.error && <p className="mt-1 text-sm text-destructive">{catalog.error.message}</p>}

      {open && deferredQ.trim() && (
        <div
          id="product-search-list"
          role="listbox"
          className="absolute z-50 mt-1 max-h-96 w-full overflow-auto rounded-md border bg-popover text-dense shadow-md"
        >
          {results.length === 0 && <div className="px-3 py-2 text-muted-foreground">Không thấy sản phẩm phù hợp.</div>}
          {results.map((p, i) => {
            const qty = available(p.sku)
            return (
              <div
                key={p.sku}
                role="option"
                aria-selected={i === active}
                // onMouseDown thay cho onClick: chạy trước blur của ô nhập nên danh sách chưa kịp đóng.
                onMouseDown={(e) => {
                  e.preventDefault()
                  choose(p)
                }}
                onMouseEnter={() => setActive(i)}
                className={cn(
                  'grid cursor-pointer grid-cols-12 items-center gap-2 px-3 py-1.5',
                  i === active && 'bg-accent',
                )}
              >
                <span className="col-span-2 font-mono">{p.sku}</span>
                <span className="col-span-5 truncate" title={p.name}>
                  {p.name}
                </span>
                <span className="col-span-1 text-muted-foreground">{p.unitName}</span>
                <span className="col-span-2 text-right font-medium">{formatVnd(unitPriceWithTax(p.price, p.taxRate))}</span>
                <span className="col-span-2 text-right">
                  {qty === undefined ? (
                    <span className="text-muted-foreground">…</span>
                  ) : qty > 0 ? (
                    <span>Tồn {qty}</span>
                  ) : (
                    <Badge variant="destructive">Hết hàng</Badge>
                  )}
                </span>
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}
