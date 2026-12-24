// [2026-11-25 Võ Hoàng] Màn Sắp xếp kệ kiểm kho (thay pos-shelf-layout.php; lưu / lấy mẫu chạy đúng handler AJAX cũ) (đóng góp)
import { useEffect, useMemo, useRef, useState, type DragEvent } from 'react'
import { ChevronDown, ChevronUp, Download, GripVertical, Plus, Scissors, Upload, X } from 'lucide-react'
import { toast } from 'sonner'
import { thietLap } from '@/api/thietLap'
import { useStockReport } from '@/api/hooks/khoTonXuat'
import { useShelfLayout, useShelfSources } from '@/api/hooks/thietLap'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { DataTable, PageShell, Section, Select } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { useDebounced } from '@/features/khoTonXuat/useDebounced'
import { useSubmitGuard } from '@/shared/ui/useSubmitGuard'
import {
  defaultOrder, fold, moveShelf, moveSku, parseShelfSheet, shelvesFromGroups, unplaced, type EditShelf, type ShelfProduct,
} from './thietLap'

// Như trang cũ (pos-shelf-layout.php + assets/js/pos-shelf-layout.js, AJAX tgs_pos_shelf_layout_*): danh sách kệ theo thứ tự đi kiểm,
// mỗi kệ một dãy mã. Màn Kiểm hàng trên điện thoại xếp theo cấu hình này; mã chưa xếp kệ thì điện thoại để cuối (theo nhóm hàng).
// Thao tác: Bắt đầu từ thứ tự hiện tại (mỗi nhóm hàng = 1 kệ), tải file mẫu / nhập Excel (Mã hàng, Tên hàng, Kệ), lấy mẫu shop khác,
// thêm kệ, đổi tên, ▲▼ đổi thứ tự kệ, thu gọn, xoá kệ (mã về "chưa xếp"), ✂ tách kệ từ một dòng, chuyển mã sang kệ khác, kéo ≡ để đổi
// chỗ (kéo được sang kệ khác / từ "chưa xếp"), tìm mã / tên (tô vàng + cuộn tới), Lưu / Xoá cấu hình. Danh mục + tồn: GET /stock-report
// (cùng nguồn tgs_pos_stock_report trang cũ dùng). Rời trang khi chưa lưu thì trình duyệt hỏi lại.

type Prompt = { title: string; value: string; onOk: (name: string) => void }
type Confirm = { title: string; description?: string; confirmLabel: string; onOk: () => void }
type Drag = { kind: 'sku'; sku: string } | { kind: 'shelf'; index: number }

export default function ShelfLayoutPage() {
  const report = useStockReport()
  const layout = useShelfLayout()
  const sources = useShelfSources()
  const ready = !!report.data && !!layout.data
  const error = report.error ?? layout.error

  const { products, order } = useMemo(() => {
    const map: Record<string, ShelfProduct> = {}
    const ord: string[] = []
    for (const r of defaultOrder(report.data?.rows ?? [])) {
      const sku = String(r.sku)
      map[sku] = { name: r.name || '', qty: Number(r.qty) || 0, group: r.strategic_groups?.[0] || 'Chưa phân nhóm' }
      ord.push(sku)
    }
    return { products: map, order: ord }
  }, [report.data])

  return (
    <PageShell
      title="Sắp xếp kệ kiểm kho"
      note="Xếp mã hàng theo đúng thứ tự kệ của shop mình. Màn Kiểm hàng trên điện thoại (Kiểm tổng, Kiểm đặc biệt hôm nay / hôm qua) sẽ hiện theo thứ tự này, chia theo tên kệ — đi một vòng là kiểm xong. Chưa cấu hình thì điện thoại xếp như cũ (theo nhóm hàng)."
    >
      <PageState ready={ready} error={error} errorTitle="Không tải được dữ liệu" onRetry={() => void (report.error ? report.refetch() : layout.refetch())}>
        {ready && (
          <Editor
            products={products}
            order={order}
            initial={layout.data!.shelves.map((s) => ({ name: s.name, skus: [...s.skus], collapsed: false }))}
            initialSavedAt={layout.data!.updated_at ?? ''}
            sources={sources.data?.sources ?? []}
          />
        )}
      </PageState>
    </PageShell>
  )
}

function Editor({
  products,
  order,
  initial,
  initialSavedAt,
  sources,
}: {
  products: Record<string, ShelfProduct>
  order: string[]
  initial: EditShelf[]
  initialSavedAt: string
  sources: { blog_id: number; name: string; count: number; shelves: number }[]
}) {
  const [shelves, setShelvesRaw] = useState<EditShelf[]>(initial)
  const [savedAt, setSavedAt] = useState(initialSavedAt)
  const [dirty, setDirty] = useState(false)
  const [showUnplaced, setShowUnplaced] = useState(false)
  const [fileNames, setFileNames] = useState<Record<string, string>>({})
  const [search, setSearch] = useState('')
  const [refId, setRefId] = useState('')
  const saveGuard = useSubmitGuard()
  const saving = saveGuard.busy
  const [prompt, setPrompt] = useState<Prompt | null>(null)
  const [confirm, setConfirm] = useState<Confirm | null>(null)
  const [moveFor, setMoveFor] = useState<{ sku: string; from: number } | null>(null)
  const drag = useRef<Drag | null>(null)
  const fileRef = useRef<HTMLInputElement>(null)
  const q = fold(useDebounced(search, 250))

  const edit = (next: EditShelf[]) => {
    setShelvesRaw(next)
    setDirty(true)
  }
  const un = useMemo(() => unplaced(order, shelves), [order, shelves])
  const placed = order.length - un.length
  const hits = useMemo(() => {
    if (!q) return new Set<string>()
    const all = [...shelves.flatMap((s) => s.skus), ...(showUnplaced ? un : [])]
    return new Set(all.filter((k) => fold(`${k} ${products[k]?.name ?? ''}`).includes(q)))
  }, [q, shelves, un, showUnplaced, products])

  // Tìm: cuộn tới dòng khớp đầu tiên (như applySearch() cũ).
  useEffect(() => {
    if (!q) return
    document.querySelector('[data-shelf-hit="true"]')?.scrollIntoView?.({ block: 'center', behavior: 'smooth' })
  }, [q, hits])

  // Rời trang khi còn thay đổi chưa lưu → trình duyệt hỏi lại.
  useEffect(() => {
    if (!dirty) return
    const h = (e: BeforeUnloadEvent) => {
      e.preventDefault()
      e.returnValue = ''
    }
    window.addEventListener('beforeunload', h)
    return () => window.removeEventListener('beforeunload', h)
  }, [dirty])

  /** Thay toàn bộ danh sách đang sửa — hỏi lại nếu đang có kệ (confirmReplace() cũ). */
  function replace(next: EditShelf[], after?: () => void) {
    const go = () => {
      edit(next)
      after?.()
    }
    if (!shelves.length) return go()
    setConfirm({ title: 'Thay toàn bộ danh sách đang sửa bằng dữ liệu mới?', description: 'Chưa lưu thì chưa ảnh hưởng điện thoại.', confirmLabel: 'Thay', onOk: go })
  }

  // Khoá đồng bộ: bấm "Lưu cấu hình" hai lần liền chỉ gửi một lần.
  async function save(list: EditShelf[], msgOk?: string) {
    await saveGuard.run(async () => {
      try {
        const res = await thietLap.shelfSave(list.map((s) => ({ name: s.name, skus: s.skus })))
        setSavedAt(res.updated_at || '')
        setShelvesRaw(res.shelves.map((s, i) => ({ name: s.name, skus: s.skus, collapsed: list[i]?.collapsed ?? false })))
        setDirty(false)
        toast.success(msgOk || res.message || 'Đã lưu.')
      } catch (e) {
        toast.error(e instanceof Error ? e.message : 'Không lưu được.')
      }
    })
  }

  async function downloadTemplate() {
    try {
      const XLSX = await import('xlsx')
      const rows: string[][] = [['Mã hàng', 'Tên hàng', 'Kệ']]
      for (const s of shelves) for (const k of s.skus) rows.push([k, products[k]?.name ?? '', s.name])
      for (const k of un) rows.push([k, products[k]?.name ?? '', ''])
      const ws = XLSX.utils.aoa_to_sheet(rows)
      ws['!cols'] = [{ wch: 16 }, { wch: 50 }, { wch: 20 }]
      // Mã hàng giữ dạng chữ (không mất số 0 đầu).
      for (let r = 1; r < rows.length; r++) {
        const c = ws[XLSX.utils.encode_cell({ r, c: 0 })] as { t?: string; z?: string } | undefined
        if (c) {
          c.t = 's'
          c.z = '@'
        }
      }
      const wb = XLSX.utils.book_new()
      XLSX.utils.book_append_sheet(wb, ws, 'Thu tu kiem')
      XLSX.writeFile(wb, 'sap-xep-ke-kiem-kho.xlsx')
    } catch {
      toast.error('Thư viện Excel chưa tải xong, thử lại sau vài giây.')
    }
  }

  async function importFile(f: File) {
    try {
      const XLSX = await import('xlsx')
      const wb = XLSX.read(await f.arrayBuffer(), { type: 'array' })
      const sheet = wb.Sheets[wb.SheetNames[0]!]!
      const m = XLSX.utils.sheet_to_json<unknown[]>(sheet, { header: 1, raw: false, defval: '' })
      const res = parseShelfSheet(m, products)
      if ('error' in res) return void toast.error(res.error)
      replace(res.shelves, () => {
        setFileNames((fn) => ({ ...fn, ...res.fileNames }))
        toast.success(
          [
            `Đã nhập ${res.count} mã vào ${res.shelves.length} kệ.`,
            res.dup ? `• Bỏ ${res.dup} dòng trùng mã.` : '',
            res.unknown ? `• ${res.unknown} mã shop chưa từng nhập/bán (chữ xám) — điện thoại không hiện, giữ để sau này có hàng là tự đúng chỗ.` : '',
            'Kiểm tra lại rồi bấm LƯU CẤU HÌNH.',
          ].filter(Boolean).join('\n'),
        )
      })
    } catch (e) {
      toast.error(`Không đọc được file: ${e instanceof Error ? e.message : String(e)}`)
    }
  }

  async function loadReference(id: string) {
    if (!id) return
    try {
      const res = await thietLap.shelfFrom(Number(id))
      const next = res.shelves.map((s) => ({ name: s.name, skus: [...s.skus], collapsed: true }))
      replace(next, () => {
        const miss = next.flatMap((s) => s.skus).filter((k) => !products[k]).length
        toast.success(
          [
            `Đã lấy mẫu của ${res.shop || 'shop kia'}.`,
            miss ? `• ${miss} mã shop mình chưa từng nhập/bán (chữ xám) — điện thoại không hiện, để nguyên cũng được.` : '',
            'Mã shop mình có mà mẫu không có sẽ nằm ở "Mã chưa xếp kệ". Chỉnh xong bấm LƯU CẤU HÌNH.',
          ].filter(Boolean).join('\n'),
        )
      })
    } catch (e) {
      toast.error(e instanceof Error ? e.message : 'Không lấy được mẫu.')
    }
  }

  const patchShelf = (i: number, p: Partial<EditShelf>) => edit(shelves.map((s, j) => (j === i ? { ...s, ...p } : s)))
  const toggle = (i: number) => setShelvesRaw((all) => all.map((s, j) => (j === i ? { ...s, collapsed: !s.collapsed } : s)))

  function split(i: number, sku: string) {
    const pos = shelves[i]!.skus.indexOf(sku)
    if (pos <= 0) return void toast.info('Đây đã là mã đầu kệ.')
    setPrompt({
      title: `Tên kệ mới (bắt đầu từ mã ${sku}):`,
      value: `Kệ ${shelves.length + 1}`,
      onOk: (name) => {
        const head = shelves[i]!.skus.slice(0, pos)
        const rest = shelves[i]!.skus.slice(pos)
        const next = shelves.map((s, j) => (j === i ? { ...s, skus: head } : s))
        next.splice(i + 1, 0, { name: name.trim() || `Kệ ${shelves.length + 1}`, skus: rest, collapsed: false })
        edit(next)
      },
    })
  }

  // ── Kéo thả (HTML5): mã → dòng (chèn trước) / thân kệ (cuối kệ); kệ → kệ (đổi chỗ) ──
  const allowDrop = (e: DragEvent) => {
    if (drag.current) e.preventDefault()
  }
  function dropOnRow(e: DragEvent, shelf: number, before: number) {
    e.preventDefault()
    e.stopPropagation()
    const d = drag.current
    drag.current = null
    if (d?.kind === 'sku') edit(moveSku(shelves, d.sku, shelf, before))
    else if (d?.kind === 'shelf') edit(moveShelf(shelves, d.index, shelf))
  }

  // STT chạy liền qua mọi kệ (kể cả kệ đang thu gọn), như trang cũ.
  const starts = shelves.reduce<number[]>((acc, _s, i) => [...acc, i === 0 ? 0 : acc[i - 1]! + shelves[i - 1]!.skus.length], [])
  return (
    <>
      <Section>
        <p role="status" className={cn('rounded-lg px-3 py-2 text-sm', savedAt && !dirty && shelves.length ? 'bg-success/10 text-success' : 'bg-muted')}>
          {!shelves.length ? (
            <>
              Shop này <b>chưa có cấu hình kệ</b> — điện thoại đang xếp theo nhóm hàng. Bấm <b>Nhập Excel</b>, <b>Bắt đầu từ thứ tự hiện tại</b> hoặc lấy mẫu shop khác.
              {dirty && <b className="text-warning"> · Có thay đổi chưa lưu</b>}
            </>
          ) : (
            <>
              <b>{shelves.length}</b> kệ · <b>{placed}</b> mã đã xếp / {order.length} mã của shop
              {un.length > 0 && ` · ${un.length} mã chưa xếp (điện thoại tự để cuối)`}
              {savedAt && ` · Lưu lúc ${savedAt}`}
              {dirty && <b className="text-warning"> · Có thay đổi CHƯA LƯU</b>}
            </>
          )}
        </p>
        <div className="flex flex-wrap items-center gap-2">
          <Button size="sm" variant="outline" onClick={() => replace(shelvesFromGroups(order, products))}>Bắt đầu từ thứ tự hiện tại</Button>
          <Button size="sm" variant="outline" onClick={() => void downloadTemplate()}><Download /> Tải file mẫu Excel</Button>
          <Button size="sm" onClick={() => fileRef.current?.click()}><Upload /> Nhập Excel</Button>
          <Input ref={fileRef} type="file" accept=".xlsx,.xls,.csv" className="hidden" aria-label="Chọn file Excel"
            onChange={(e) => {
              const f = e.target.files?.[0]
              e.target.value = ''
              if (f) void importFile(f)
            }} />
          {sources.length > 0 && (
            <span className="flex items-center gap-1 rounded-lg border border-dashed px-2 py-1">
              <Label htmlFor="shl-ref" className="text-xs font-normal text-muted-foreground">Tham khảo shop khác:</Label>
              <Select id="shl-ref" className="max-w-80" value={refId || String(sources[0]!.blog_id)} onChange={(e) => setRefId(e.target.value)}>
                {sources.map((s) => (
                  <option key={s.blog_id} value={s.blog_id}>{`${s.name} — ${s.count} mã / ${s.shelves} kệ`}</option>
                ))}
              </Select>
              <Button size="sm" variant="outline" onClick={() => void loadReference(refId || String(sources[0]!.blog_id))}>Lấy mẫu</Button>
            </span>
          )}
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button size="sm" variant="outline"
            onClick={() => setPrompt({ title: 'Tên kệ mới:', value: `Kệ ${shelves.length + 1}`, onOk: (name) => edit([...shelves, { name: name.trim() || `Kệ ${shelves.length + 1}`, skus: [], collapsed: false }]) })}>
            <Plus /> Thêm kệ
          </Button>
          <Input type="search" aria-label="Tìm mã / tên trong danh sách" className="w-64" placeholder="Tìm mã / tên trong danh sách…" value={search} onChange={(e) => setSearch(e.target.value)} />
          <span className="flex-1" />
          <Button size="sm" variant="destructive"
            onClick={() => setConfirm({ title: 'Xoá cấu hình kệ của shop?', description: 'Điện thoại sẽ quay về xếp theo nhóm hàng như cũ.', confirmLabel: 'Xoá cấu hình', onOk: () => void save([], 'Đã xoá cấu hình kệ.') })}>
            Xoá cấu hình
          </Button>
          <Button size="sm" disabled={saving}
            onClick={() => (shelves.some((s) => s.skus.length) ? void save(shelves) : void toast.error('Chưa có mã nào trong kệ để lưu.'))}>
            {saving ? 'Đang lưu…' : 'Lưu cấu hình'}
          </Button>
        </div>
        <p className="text-xs text-muted-foreground">
          File Excel: cột <b>Mã hàng</b> (bắt buộc), <b>Tên hàng</b> (để tham khảo), <b>Kệ</b> (không bắt buộc — ô trống lấy theo kệ dòng trên). Thứ tự dòng = thứ tự đi
          kiểm. Không có cột Kệ thì vào 1 kệ, sau đó bấm <b>✂</b> ở dòng bất kỳ để tách kệ từ dòng đó. Kéo <b>≡</b> để đổi chỗ (kéo được sang kệ khác).
        </p>
      </Section>

      {!shelves.length && (
        <Section>
          <p className="py-6 text-center text-sm text-muted-foreground">
            Chưa có kệ nào.
            <br />
            Nhập file Excel, hoặc bấm <b>Bắt đầu từ thứ tự hiện tại</b> để có sẵn danh sách theo nhóm hàng rồi chỉnh lại.
          </p>
        </Section>
      )}

      {shelves.map((sh, i) => (
        <section key={i} aria-label={`Kệ ${sh.name}`} className="rounded-lg border bg-card" onDragOver={allowDrop} onDrop={(e) => dropOnRow(e, i, -1)}>
          <div className="flex flex-wrap items-center gap-2 border-b bg-muted/50 px-2 py-1.5">
            <span draggable title="Kéo để đổi thứ tự kệ" aria-label={`Kéo kệ ${sh.name}`} className="cursor-grab text-muted-foreground"
              onDragStart={() => { drag.current = { kind: 'shelf', index: i } }} onDragEnd={() => { drag.current = null }}>
              <GripVertical className="size-4" />
            </span>
            <ShelfName key={sh.name} value={sh.name} onCommit={(v) => patchShelf(i, { name: v.trim() || sh.name })} />
            <span className="text-xs text-muted-foreground">{sh.skus.length} mã</span>
            <span className="ml-auto flex gap-1">
              <Button size="icon-xs" variant="outline" aria-label={`Đưa kệ ${sh.name} lên`} disabled={i === 0} onClick={() => edit(moveShelf(shelves, i, i - 1))}><ChevronUp /></Button>
              <Button size="icon-xs" variant="outline" aria-label={`Đưa kệ ${sh.name} xuống`} disabled={i === shelves.length - 1} onClick={() => edit(moveShelf(shelves, i, i + 1))}><ChevronDown /></Button>
              <Button size="xs" variant="outline" onClick={() => toggle(i)}>{sh.collapsed ? 'Mở' : 'Thu gọn'}</Button>
              <Button size="icon-xs" variant="outline" aria-label={`Xoá kệ ${sh.name}`}
                onClick={() => setConfirm({ title: `Xoá kệ "${sh.name}"?`, description: 'Các mã trong kệ chuyển về "chưa xếp kệ".', confirmLabel: 'Xoá kệ', onOk: () => edit(shelves.filter((_, j) => j !== i)) })}>
                <X />
              </Button>
            </span>
          </div>
          {!sh.collapsed && (
            <DataTable framed={false}>
              <TableBody>
                {sh.skus.length === 0 && (
                  <TableRow className="hover:bg-transparent"><TableCell className="py-3 text-center text-xs text-muted-foreground">Kéo mã vào đây</TableCell></TableRow>
                )}
                {sh.skus.map((k, pos) => {
                  return (
                    <SkuRow key={k} sku={k} stt={starts[i]! + pos + 1} product={products[k]} fileName={fileNames[k]} hit={hits.has(k)}
                      onDragStart={() => { drag.current = { kind: 'sku', sku: k } }} onDragOver={allowDrop} onDrop={(e) => dropOnRow(e, i, pos)}
                      onSplit={() => split(i, k)} onMove={shelves.length > 1 ? () => setMoveFor({ sku: k, from: i }) : undefined} />
                  )
                })}
              </TableBody>
            </DataTable>
          )}
        </section>
      ))}

      {shelves.length > 0 && un.length > 0 && (
        <section aria-label="Mã chưa xếp kệ" className="rounded-lg border bg-card">
          <div className="flex flex-wrap items-center gap-2 border-b bg-warning/10 px-2 py-1.5">
            <b>Mã chưa xếp kệ ({un.length})</b>
            <span className="text-xs text-muted-foreground">điện thoại tự để cuối, theo nhóm hàng — kéo vào kệ nếu muốn</span>
            <Button size="xs" variant="outline" className="ml-auto" onClick={() => setShowUnplaced((v) => !v)}>{showUnplaced ? 'Thu gọn' : 'Mở'}</Button>
          </div>
          {showUnplaced && (
            <DataTable framed={false}>
              <TableBody>
                {un.map((k) => (
                  <SkuRow key={k} sku={k} stt="" product={products[k]} fileName={fileNames[k]} hit={hits.has(k)}
                    onDragStart={() => { drag.current = { kind: 'sku', sku: k } }} onMove={() => setMoveFor({ sku: k, from: -1 })} />
                ))}
              </TableBody>
            </DataTable>
          )}
        </section>
      )}

      <NameDialog prompt={prompt} onClose={() => setPrompt(null)} />
      <ConfirmDialog restoreFocus open={confirm !== null} onOpenChange={(o) => !o && setConfirm(null)} title={confirm?.title ?? ''} description={confirm?.description}
        confirmLabel={confirm?.confirmLabel} destructive onConfirm={() => { const c = confirm; setConfirm(null); c?.onOk() }} />
      <Dialog open={moveFor !== null} onOpenChange={(o) => !o && setMoveFor(null)}>
        <DialogContent restoreFocus className="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Chuyển mã {moveFor?.sku} sang kệ…</DialogTitle>
            <DialogDescription>Mã được thêm vào cuối kệ đã chọn.</DialogDescription>
          </DialogHeader>
          <div className="flex max-h-80 flex-col gap-1 overflow-auto">
            {shelves.map((s, j) =>
              j === moveFor?.from ? null : (
                <Button key={j} variant="outline" className="justify-start" onClick={() => { if (moveFor) edit(moveSku(shelves, moveFor.sku, j)); setMoveFor(null) }}>
                  → {s.name}
                </Button>
              ),
            )}
          </div>
        </DialogContent>
      </Dialog>
    </>
  )
}

/** Ô tên kệ: sửa tự do, rời ô / Enter mới ghi (sự kiện change của trang cũ). */
function ShelfName({ value, onCommit }: { value: string; onCommit: (v: string) => void }) {
  const [v, setV] = useState(value)
  return (
    <Input aria-label="Tên kệ" maxLength={60} className="h-7 max-w-90 min-w-30 flex-1 font-semibold" value={v}
      onChange={(e) => setV(e.target.value)} onBlur={() => v !== value && onCommit(v)} onKeyDown={(e) => e.key === 'Enter' && (e.target as HTMLInputElement).blur()} />
  )
}

function SkuRow(p: {
  sku: string
  stt: number | string
  product?: ShelfProduct
  fileName?: string
  hit: boolean
  onDragStart: () => void
  onDragOver?: (e: DragEvent) => void
  onDrop?: (e: DragEvent) => void
  onSplit?: () => void
  onMove?: () => void
}) {
  const known = !!p.product
  return (
    <TableRow data-sku={p.sku} data-shelf-hit={p.hit ? 'true' : undefined} className={cn(p.hit && 'bg-warning/20')} onDragOver={p.onDragOver} onDrop={p.onDrop}>
      <TableCell className="w-6">
        <span draggable title="Kéo để đổi chỗ" aria-label={`Kéo mã ${p.sku}`} className="cursor-grab text-muted-foreground" onDragStart={p.onDragStart}>
          <GripVertical className="size-4" />
        </span>
      </TableCell>
      <TableCell className="w-12 text-right text-muted-foreground tabular-nums">{p.stt}</TableCell>
      <TableCell className="w-32 font-semibold tabular-nums">{p.sku}</TableCell>
      <TableCell className={cn('max-w-0 truncate', !known && 'text-muted-foreground italic')} title={p.product?.name ?? ''}>
        {known ? p.product!.name : `${p.fileName ? `${p.fileName} — ` : ''}(shop chưa từng nhập/bán mã này — điện thoại không hiện)`}
      </TableCell>
      <TableCell className="w-20 text-right text-muted-foreground tabular-nums">{known ? (Math.round(p.product!.qty * 100) / 100).toLocaleString('vi-VN') : ''}</TableCell>
      <TableCell className="w-40 text-right whitespace-nowrap">
        {p.onSplit && (
          <Button size="icon-xs" variant="ghost" aria-label={`Tách kệ mới từ mã ${p.sku}`} title="Tách kệ mới bắt đầu từ dòng này" onClick={p.onSplit}>
            <Scissors />
          </Button>
        )}
        {p.onMove && (
          <Button size="xs" variant="ghost" aria-label={`Chuyển kệ mã ${p.sku}`} onClick={p.onMove}>
            Chuyển kệ…
          </Button>
        )}
      </TableCell>
    </TableRow>
  )
}

function NameDialog({ prompt, onClose }: { prompt: Prompt | null; onClose: () => void }) {
  return (
    <Dialog open={prompt !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>{prompt?.title}</DialogTitle>
          <DialogDescription>Tên kệ tối đa 60 ký tự.</DialogDescription>
        </DialogHeader>
        {prompt && <NameForm key={`${prompt.title}|${prompt.value}`} prompt={prompt} onClose={onClose} />}
      </DialogContent>
    </Dialog>
  )
}

function NameForm({ prompt, onClose }: { prompt: Prompt; onClose: () => void }) {
  const [v, setV] = useState(prompt.value)
  return (
    <form
      onSubmit={(e) => {
        e.preventDefault()
        prompt.onOk(v)
        onClose()
      }}
    >
      <Input aria-label="Tên kệ mới" maxLength={60} autoFocus value={v} onChange={(e) => setV(e.target.value)} />
      <DialogFooter className="mt-3">
        <Button type="button" variant="outline" onClick={onClose}>Huỷ</Button>
        <Button type="submit">Đồng ý</Button>
      </DialogFooter>
    </form>
  )
}
