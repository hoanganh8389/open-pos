// [2026-11-27 Võ Hoàng] Đăng ký max hàng có sẵn: gõ ô "Tìm mã" xổ xuống BẢNG như màn POS cũ — STT, mã, tên, max hiện tại, số ngày đo,
// tốc bán / ngày, gõ thẳng Max mới + ghi chú dòng, cảnh báo; dòng có Max mới vào phiếu ngay (đóng góp)
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react'
import { X } from 'lucide-react'
import { useCatalogSearch } from '@/api/hooks'
import { useMaxSuggest } from '@/api/hooks/maxRequests'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { useDebounced } from '@/features/khoTonXuat/useDebounced'
import { dropdownRows, existingHint, upsertTyped, type ExistingRow } from './maxRequest'
import { qty } from './thietLap'

export function MaxSearchDropdown({ shop, rows, onRows, suggested }: {
  shop: string
  /** Dòng đang soạn của phiếu (đã gõ / đã tải gợi ý). */
  rows: ExistingRow[]
  onRows: (update: (cur: ExistingRow[]) => ExistingRow[]) => void
  /** Mã đã tải từ "Tải gợi ý của shop": xoá trắng ở bảng xổ không bỏ dòng. */
  suggested: ReadonlySet<string>
}) {
  const [text, setText] = useState('')
  const [now, setNow] = useState<string | null>(null)
  const [open, setOpen] = useState(false)
  const debounced = useDebounced(text, 300)
  const term = (now ?? debounced).trim()
  const found = useCatalogSearch(open ? term : '')
  const sug = useMaxSuggest(shop, open && !!term)
  const box = useRef<HTMLDivElement>(null)

  // Bấm ra ngoài khung thì thu lại (giữ chữ đang tìm, bấm vào ô là xổ lại).
  useEffect(() => {
    if (!open) return
    const off = (e: MouseEvent) => {
      if (box.current && !box.current.contains(e.target as Node)) setOpen(false)
    }
    document.addEventListener('mousedown', off)
    return () => document.removeEventListener('mousedown', off)
  }, [open])

  const view = useMemo(() => dropdownRows(found.data ?? [], sug.data, rows), [found.data, sug.data, rows])

  function type(r: ExistingRow, p: Partial<Pick<ExistingRow, 'raw' | 'note'>>) {
    onRows((cur) => upsertTyped(cur, { ...r, ...p }, suggested.has(r.sku)))
  }

  function searchNow() {
    setNow(text)
    setOpen(true)
  }

  function inputKeys(e: KeyboardEvent<HTMLInputElement>) {
    if (e.key === 'Enter') {
      e.preventDefault()
      searchNow()
    } else if (e.key === 'Escape') {
      setOpen(false)
    } else if (e.key === 'ArrowDown' && open) {
      e.preventDefault()
      box.current?.querySelector<HTMLInputElement>('input[data-max-row="0"]')?.focus()
    }
  }

  /** Enter / mũi tên ở ô Max mới: sang ô Max mới dòng dưới / trên (gõ nhanh như POS cũ). */
  function cellKeys(e: KeyboardEvent<HTMLInputElement>, i: number) {
    const go = (j: number) => box.current?.querySelector<HTMLInputElement>(`input[data-max-row="${j}"]`)?.focus()
    if (e.key === 'Enter' || e.key === 'ArrowDown') {
      e.preventDefault()
      go(i + 1)
    } else if (e.key === 'ArrowUp') {
      e.preventDefault()
      if (i === 0) box.current?.querySelector<HTMLInputElement>('input[data-max-search]')?.focus()
      else go(i - 1)
    } else if (e.key === 'Escape') {
      setOpen(false)
    }
  }

  const showing = open && !!term
  return (
    <div ref={box} className="relative flex flex-col gap-2">
      <div className="flex flex-wrap items-center gap-2">
        <div className="relative max-w-xl flex-1">
          <Input
            data-max-search
            type="search"
            aria-label="Tìm mã hàng để thêm"
            aria-expanded={showing}
            className="pr-8"
            placeholder="Tìm mã, tên hàng, barcode — xổ bảng để gõ Max mới"
            value={text}
            onFocus={() => text.trim() && setOpen(true)}
            onChange={(e) => {
              setText(e.target.value)
              setNow(null)
              setOpen(!!e.target.value.trim())
            }}
            onKeyDown={inputKeys}
          />
          {text && (
            <button type="button" aria-label="Xoá chữ tìm" className="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
              onClick={() => { setText(''); setNow(null); setOpen(false) }}>
              <X className="size-4" />
            </button>
          )}
        </div>
        <Button size="sm" variant="outline" onClick={searchNow} disabled={!text.trim()}>Tìm</Button>
        {showing && <span className="text-sm text-muted-foreground">{found.data ? `${view.length} mã` : 'Đang tìm…'}</span>}
      </div>

      {showing && (
        <div role="dialog" aria-label="Kết quả tìm mã hàng" className="absolute top-full right-0 left-0 z-30 mt-1 rounded-md border bg-popover shadow-lg">
          <div className="max-h-[60vh] overflow-auto">
            <Table>
              <TableHeader className="sticky top-0 z-10 bg-muted">
                <TableRow>
                  <TableHead className="w-12 text-center">STT</TableHead>
                  <TableHead>Mã hàng</TableHead>
                  <TableHead>Tên hàng</TableHead>
                  <TableHead className="text-right">Max hiện tại</TableHead>
                  <TableHead className="text-center">Đang đo (ngày)</TableHead>
                  <TableHead className="text-center">Tốc bán / ngày</TableHead>
                  <TableHead>Max mới</TableHead>
                  <TableHead>Ghi chú dòng</TableHead>
                  <TableHead>Cảnh báo</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {found.isFetching && !found.data && (
                  <TableRow><TableCell colSpan={9} className="py-6 text-center text-muted-foreground">Đang tìm…</TableCell></TableRow>
                )}
                {found.data && view.length === 0 && (
                  <TableRow><TableCell colSpan={9} className="py-6 text-center text-muted-foreground">Không thấy mã hàng.</TableCell></TableRow>
                )}
                {view.map((r, i) => {
                  const h = existingHint(r)
                  return (
                    <TableRow key={r.sku} className={cn(h.send && 'bg-success/10', h.tone === 'danger' && 'bg-destructive/10')}>
                      <TableCell className="text-center text-muted-foreground">{i + 1}</TableCell>
                      <TableCell className="font-semibold whitespace-nowrap">{r.sku}</TableCell>
                      <TableCell className="max-w-xs truncate" title={r.name}>{r.name}</TableCell>
                      <TableCell className="text-right">{qty(r.currentMax ?? 0)}</TableCell>
                      <TableCell className="text-center text-muted-foreground">{r.windowDays ?? '-'}</TableCell>
                      <TableCell className="text-center text-muted-foreground">{r.avgPerDay ? qty(r.avgPerDay) : '-'}</TableCell>
                      <TableCell>
                        <Input data-max-row={i} type="number" min={0} step={1} className="h-8 w-28" placeholder="Max mới" aria-label={`Max mới ${r.sku}`}
                          value={r.raw} onChange={(e) => type(r, { raw: e.target.value })} onKeyDown={(e) => cellKeys(e, i)} />
                      </TableCell>
                      <TableCell>
                        <Input className="h-8 w-44" maxLength={300} placeholder="Ghi chú dòng" aria-label={`Ghi chú ${r.sku}`}
                          value={r.note} onChange={(e) => type(r, { note: e.target.value })} />
                      </TableCell>
                      <TableCell className={cn('text-xs whitespace-nowrap', h.tone === 'danger' && 'text-destructive', h.tone === 'success' && 'text-success', h.tone === 'muted' && 'text-muted-foreground')}>{h.text}</TableCell>
                    </TableRow>
                  )
                })}
              </TableBody>
            </Table>
          </div>
          <div className="flex items-center justify-between gap-2 border-t px-3 py-2 text-xs text-muted-foreground">
            <span>{sug.error ? 'Không tải được gợi ý của kế toán — max hiện tại / tốc bán hiện 0.' : 'Gõ Max mới là dòng vào phiếu ngay. Enter / ↓ sang dòng dưới, Esc thu lại.'}</span>
            <Button size="xs" variant="ghost" onClick={() => setOpen(false)}>Thu lại</Button>
          </div>
        </div>
      )}
    </div>
  )
}
