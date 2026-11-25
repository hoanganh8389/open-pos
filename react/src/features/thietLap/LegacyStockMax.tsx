// [2026-11-25 Võ Hoàng] Tab "Phiếu cũ (website)" của 2 màn đăng ký max: phiếu ở bảng website giữ nguyên, CHỈ XEM (đóng góp)
import { useState } from 'react'
import { Eye } from 'lucide-react'
import { toast } from 'sonner'
import type { NwDetail } from '@/api/thietLap'
import { useExDetail, useExList, useNwDetail, useNwList } from '@/api/hooks/thietLap'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { downloadXlsxBook, fileStamp } from '@/shared/excel'
import { ExportButton } from '@/shared/ui/actions'
import { DataTable, EmptyRow, FilterBar, Section, Select } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { useDebounced } from '@/features/khoTonXuat/useDebounced'
import { StatusBadge } from './parts'
import { exDetailSheets, exListSheet, nwDetailSheets, nwListSheet } from './stockMaxExcel'
import { detailWarnings, qty } from './thietLap'

// Phiếu lập trước khi shop chuyển sang POS React nằm ở bảng website (wp_global_stock_max_*, REST tgs-pos/v1 = AJAX cũ). Không chuyển
// sang kế toán, không sửa / duyệt / áp dụng ở đây — chỉ xem và xuất Excel. Shop còn chạy POS cũ vẫn làm đủ luồng ở trang cũ.

const NOTE = 'Phiếu lập ở website trước khi chuyển sang kế toán — chỉ xem, không sửa / duyệt được ở đây. Phiếu mới lập ở tab "Phiếu đăng ký".'

async function exportBook(name: string, sheets: Parameters<typeof downloadXlsxBook>[1], setBusy: (b: boolean) => void) {
  setBusy(true)
  try {
    await downloadXlsxBook(name, sheets)
  } catch {
    toast.error('Không xuất được Excel.')
  } finally {
    setBusy(false)
  }
}

function Filters({ search, status, onSearch, onStatus, options }: { search: string; status: string; onSearch: (v: string) => void; onStatus: (v: string) => void; options: [string, string][] }) {
  return (
    <FilterBar>
      <Input type="search" aria-label="Tìm phiếu cũ" className="w-72" placeholder="Tìm mã phiếu, tiêu đề..." value={search} onChange={(e) => onSearch(e.target.value)} />
      <Select aria-label="Trạng thái phiếu cũ" value={status} onChange={(e) => onStatus(e.target.value)}>
        <option value="">Tất cả trạng thái</option>
        {options.map(([v, l]) => (
          <option key={v} value={v}>
            {l}
          </option>
        ))}
      </Select>
    </FilterBar>
  )
}

/* ── Hàng có sẵn ──────────────────────────────────────────────────────────────────────────────────────────────────────── */

export function LegacyExisting() {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [openId, setOpenId] = useState<number | null>(null)
  const list = useExList({ status, search: useDebounced(search, 250) })
  const rows = list.data?.items ?? []
  const [busy, setBusy] = useState(false)
  return (
    <div className="flex flex-col gap-3">
      <Section
        title="Phiếu cũ (website)"
        description={NOTE}
        actions={<ExportButton busy={busy || !list.data} onClick={() => void exportBook(`dang-ky-max-hang-co-san-website-${fileStamp()}.xlsx`, [exListSheet(rows)], setBusy)} />}
      >
        <Filters search={search} status={status} onSearch={setSearch} onStatus={setStatus}
          options={[['submitted', 'Chờ kho duyệt'], ['approved', 'Đã duyệt'], ['applied', 'Đã cập nhật max'], ['cancelled', 'Đã hủy']]} />
        <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được phiếu cũ của website" onRetry={() => void list.refetch()}>
          <DataTable framed={false}>
            <TableHeader>
              <TableRow>
                <TableHead>Phiếu</TableHead>
                <TableHead>Trạng thái</TableHead>
                <TableHead>Tóm tắt</TableHead>
                <TableHead>Thời gian</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && <EmptyRow colSpan={5}>Không có phiếu cũ.</EmptyRow>}
              {rows.map((r) => (
                <TableRow key={String(r.request_id)}>
                  <TableCell>
                    <div className="font-medium">{r.request_title || r.request_code}</div>
                    <div className="text-xs text-muted-foreground">{r.request_code} · {r.shop_blog_name_cache ?? ''} · {String(r.changed_count || r.item_count || 0)} SKU</div>
                  </TableCell>
                  <TableCell><StatusBadge status={r.status} label={r.status_label} /></TableCell>
                  <TableCell className="max-w-md whitespace-normal text-muted-foreground">{r.summary || r.note || '-'}</TableCell>
                  <TableCell className="text-xs whitespace-nowrap text-muted-foreground">
                    <div>Tạo: {r.created_at || '-'}</div>
                    <div>Cập nhật: {r.updated_at || '-'}</div>
                  </TableCell>
                  <TableCell className="text-right">
                    <Button size="sm" variant="outline" aria-label={`Xem phiếu cũ ${r.request_code}`} onClick={() => setOpenId(Number(r.request_id))}>
                      <Eye /> Xem
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
        </PageState>
      </Section>
      {openId && <ExistingDetail id={openId} />}
    </div>
  )
}

function ExistingDetail({ id }: { id: number }) {
  const d = useExDetail(id)
  const [busy, setBusy] = useState(false)
  if (d.isLoading) return <LoadingState />
  if (d.error) return <ErrorState title="Không mở được phiếu cũ" error={d.error} onRetry={() => void d.refetch()} />
  if (!d.data) return null
  const data = d.data
  const r = data.request
  return (
    <Section
      label="Phiếu cũ đang xem"
      title={`${r.request_title || 'Phiếu đăng ký Max'} · ${r.status_label || r.status}`}
      description={`${r.request_code} · ${r.shop_blog_name_cache ?? ''} · chỉ xem`}
      actions={<ExportButton busy={busy} onClick={() => void exportBook(`${r.request_code || `dang-ky-max-${id}`}.xlsx`, exDetailSheets(data), setBusy)} />}
    >
      {(r.note || r.warehouse_note) && (
        <p className="text-sm">
          {r.note ? `Ghi chú shop: ${r.note}` : ''} {r.warehouse_note ? `· Ghi chú kho: ${r.warehouse_note}` : ''}
        </p>
      )}
      <DataTable>
        <TableHeader>
          <TableRow>
            <TableHead>Mã hàng</TableHead>
            <TableHead>Tên hàng</TableHead>
            <TableHead className="text-right">Max lúc tạo</TableHead>
            <TableHead className="text-right">Max đề xuất</TableHead>
            <TableHead className="text-right">Max kho chốt</TableHead>
            <TableHead>Ghi chú shop</TableHead>
            <TableHead>Ghi chú kho</TableHead>
            <TableHead>Cảnh báo</TableHead>
          </TableRow>
        </TableHeader>
        <TableBody>
          {data.items.length === 0 && <EmptyRow colSpan={8}>Phiếu chưa có dòng SKU.</EmptyRow>}
          {data.items.map((it) => {
            const warns = detailWarnings(it)
            return (
              <TableRow key={String(it.item_id)}>
                <TableCell className="font-semibold whitespace-nowrap">{it.product_sku}</TableCell>
                <TableCell className="max-w-xs whitespace-normal">{it.product_name}</TableCell>
                <TableCell className="text-right text-muted-foreground">{it.current_max_qty_display || qty(it.current_max_qty)}</TableCell>
                <TableCell className="text-right font-semibold text-primary">{it.proposed_max_qty_display || qty(it.proposed_max_qty)}</TableCell>
                <TableCell className="text-right">{it.warehouse_max_qty_display || '-'}</TableCell>
                <TableCell className="text-muted-foreground">{it.shop_note || '-'}</TableCell>
                <TableCell className="text-muted-foreground">{it.warehouse_note || '-'}</TableCell>
                <TableCell className="text-xs text-muted-foreground">{warns.length ? warns.join(' • ') : '-'}</TableCell>
              </TableRow>
            )
          })}
        </TableBody>
      </DataTable>
    </Section>
  )
}

/* ── Hàng mới ─────────────────────────────────────────────────────────────────────────────────────────────────────────── */

export function LegacyNew() {
  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [openId, setOpenId] = useState<number | null>(null)
  const list = useNwList({ status, search: useDebounced(search, 250) })
  const rows = list.data?.items ?? []
  const [busy, setBusy] = useState(false)
  return (
    <div className="flex flex-col gap-3">
      <Section
        title="Phiếu cũ (website)"
        description={NOTE}
        actions={<ExportButton busy={busy || !list.data} onClick={() => void exportBook(`dang-ky-max-hang-moi-website-${fileStamp()}.xlsx`, [nwListSheet(rows)], setBusy)} />}
      >
        <Filters search={search} status={status} onSearch={setSearch} onStatus={setStatus}
          options={[['open', 'Đang đăng ký'], ['approved', 'Đã duyệt'], ['cancelled', 'Đã hủy'], ['applied', 'Đã áp dụng']]} />
        <PageState ready={!!list.data} error={list.error} errorTitle="Không tải được phiếu cũ của website" onRetry={() => void list.refetch()}>
          <DataTable framed={false}>
            <TableHeader>
              <TableRow>
                <TableHead>Phiếu</TableHead>
                <TableHead>Trạng thái</TableHead>
                <TableHead />
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && <EmptyRow colSpan={3}>Không có phiếu cũ.</EmptyRow>}
              {rows.map((r) => (
                <TableRow key={String(r.request_id)}>
                  <TableCell>
                    <div className="font-medium">{r.request_title || r.request_code}</div>
                    <div className="text-xs text-muted-foreground">
                      {r.request_code} · {String(r.item_count ?? 0)} sản phẩm · {String(r.real_shop_count || r.shop_count || 0)} shop · đã điền {String(r.filled_cells || 0)} ô
                    </div>
                  </TableCell>
                  <TableCell><StatusBadge status={r.status} label={r.status_label} /></TableCell>
                  <TableCell className="text-right">
                    <Button size="sm" variant="outline" aria-label={`Xem phiếu cũ ${r.request_code}`} onClick={() => setOpenId(Number(r.request_id))}>
                      <Eye /> Xem
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
        </PageState>
      </Section>
      {openId && <NewDetail id={openId} />}
    </div>
  )
}

type NwValues = Record<string, Record<string, { max_qty?: unknown; note?: string | null }>>
const valuesOf = (d: NwDetail): NwValues => (Array.isArray(d.values) ? {} : (d.values as NwValues))

function NewDetail({ id }: { id: number }) {
  const d = useNwDetail(id)
  const [busy, setBusy] = useState(false)
  if (d.isLoading) return <LoadingState />
  if (d.error) return <ErrorState title="Không mở được phiếu cũ" error={d.error} onRetry={() => void d.refetch()} />
  if (!d.data) return null
  const data = d.data
  const r = data.request
  const values = valuesOf(data)
  return (
    <Section
      label="Phiếu cũ đang xem"
      title={`${r.request_title || r.request_code || 'Phiếu đăng ký'} · ${r.status_label || r.status}`}
      description={`${r.request_code ?? ''} · chỉ xem`}
      actions={<ExportButton busy={busy} onClick={() => void exportBook(`${r.request_code || `dang-ky-max-moi-${id}`}.xlsx`, nwDetailSheets(data), setBusy)} />}
    >
      <DataTable>
        <TableHeader>
          <TableRow>
            <TableHead>Mã SKU</TableHead>
            <TableHead>Tên hàng</TableHead>
            {data.shops.map((s) => (
              <TableHead key={String(s.request_shop_id)} className="text-right">{s.target_blog_name_cache || s.target_blog_code_cache || String(s.target_blog_id)}</TableHead>
            ))}
          </TableRow>
        </TableHeader>
        <TableBody>
          {data.items.length === 0 && <EmptyRow colSpan={2 + data.shops.length}>Phiếu chưa có sản phẩm.</EmptyRow>}
          {data.items.map((it) => {
            const rv = values[String(it.request_item_id)] ?? {}
            return (
              <TableRow key={String(it.request_item_id)}>
                <TableCell className="whitespace-nowrap">{it.product_sku || '-'}</TableCell>
                <TableCell className="max-w-xs whitespace-normal">{it.product_name}</TableCell>
                {data.shops.map((s) => (
                  <TableCell key={String(s.request_shop_id)} className="text-right">{qty(rv[String(s.request_shop_id)]?.max_qty) || '-'}</TableCell>
                ))}
              </TableRow>
            )
          })}
        </TableBody>
      </DataTable>
    </Section>
  )
}
