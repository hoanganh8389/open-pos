// [2026-11-25 Võ Hoàng] Màn Chính sách bán hàng (thay pos-selling-policies.php): chương trình đang hiệu lực từ Core kế toán (đóng góp)
import { useMemo, useState } from 'react'
import { Check } from 'lucide-react'
import { formatVnd } from '@tgs/pos-core'
import { useCorePolicies, usePolicyRegistry } from '@/api/hooks/wpPages'
import { useSession } from '@/api/session'
import { Badge } from '@/components/ui/badge'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, PageShell } from '@/shared/ui/page'
import { PageState } from '@/shared/ui/states'
import { policyNames, policyRow, policySheetRows, runningAt, searchPolicies, type PolicyRow } from './policyRows'
import { DateInput } from '@/shared/ui/date'

// Như trang cũ: ô tìm (mã, nội dung, SKU, chi nhánh…), số chương trình, bảng các cột đánh dấu, bấm dòng xem chi tiết, Xuất Excel.
// Khác: nguồn là Core kế toán (bản đang hiệu lực tại ngày chọn, chi nhánh của máy, kênh POS) — thêm cột bản, hiệu lực.
// [2026-12-03 Võ Hoàng] Chốt 03/12: cột Tên chương trình + Mô tả (BH18) thay Khuôn luật + Nội dung; chỉ hiện chương trình đang chạy tại
// ngày chọn, còn lại ẩn. Khuôn luật + nội dung vẫn xem ở hộp chi tiết (bấm dòng) (đóng góp)

function Tick({ on }: { on: boolean }) {
  return on ? <Check className="mx-auto size-4 text-primary" aria-label="Có" /> : <span className="sr-only">Không</span>
}

export default function SellingPoliciesPage() {
  const branch = useSession((s) => s.branchCode)
  const [at, setAt] = useState(localBusinessDate())
  const [q, setQ] = useState('')
  const [open, setOpen] = useState<PolicyRow | null>(null)
  const list = useCorePolicies(at, branch)
  const registry = usePolicyRegistry()
  const names = useMemo(() => policyNames(registry.data ?? []), [registry.data])
  const all = useMemo(() => (list.data?.items ?? []).filter((p) => runningAt(p, at)).map((p) => policyRow(p, names)), [list.data, names, at])
  const rows = useMemo(() => searchPolicies(all, q), [all, q])

  // Xuất Excel qua ExcelExportButton: khoá bấm lặp trong lúc tạo tệp, báo khi không có dòng, báo lỗi chung khi hỏng.
  async function exportExcel() {
    await downloadXlsx(`chinh-sach-ban-hang-${at}-${fileStamp()}.xlsx`, 'Chính sách', policySheetRows(rows), [5, 18, 36, 44, 30, 9, 9, 9, 9, 13, 22, 22, 5])
  }

  return (
    <PageShell
      title="Chính sách bán hàng"
      note={
        <>
          Chương trình bán do phần mềm kế toán phát hành, đang chạy ngày {at.split('-').reverse().join('/')}
          {branch ? ` ở chi nhánh ${branch}` : ''}, kênh bán tại quầy.
        </>
      }
      actions={
        <>
          <RefreshButton fetching={list.isFetching || registry.isFetching} onClick={() => void Promise.all([list.refetch(), registry.refetch()])} />
          <ExcelExportButton hasRows={rows.length > 0} emptyMessage="Không có chính sách nào để xuất." download={exportExcel} />
        </>
      }
      filters={
        <>
          <DateInput label="Hiệu lực tại ngày" className="w-40" value={at} onChange={(v) => v && setAt(v)} />
          <Input
            type="search"
            aria-label="Tìm chính sách"
            className="w-72"
            placeholder="Mã, tên, mô tả, SKU, chi nhánh..."
            value={q}
            onChange={(e) => setQ(e.target.value)}
          />
          <Badge variant="secondary" className="ml-auto">
            {rows.length.toLocaleString('vi-VN')} chương trình
          </Badge>
        </>
      }
    >
      <PageState
        ready={!!list.data}
        error={list.error}
        errorTitle="Không đọc được chính sách từ phần mềm kế toán"
        onRetry={() => void list.refetch()}
        loadingText="Đang tải danh sách chính sách…"
        empty={rows.length === 0}
        emptyText="Không có chương trình đang chạy phù hợp."
      >
        <DataTable>
          <TableHeader>
            <TableRow>
              <TableHead className="w-12 text-center">STT</TableHead>
              <TableHead>Mã chính sách</TableHead>
              <TableHead>Tên chương trình</TableHead>
              <TableHead>Mô tả</TableHead>
              <TableHead className="text-center">Áp dụng đồng thời</TableHead>
              <TableHead className="text-center">Theo ngày</TableHead>
              <TableHead className="text-center">Theo giờ</TableHead>
              <TableHead className="text-center">Theo thứ</TableHead>
              <TableHead className="text-right">Hoá đơn từ</TableHead>
              <TableHead className="text-center">Một số CN</TableHead>
              <TableHead>Hiệu lực</TableHead>
              <TableHead className="text-right">Bản</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {rows.map((r, i) => (
              <TableRow key={r.key} className="cursor-pointer" onClick={() => setOpen(r)}>
                <TableCell className="text-center text-muted-foreground">{i + 1}</TableCell>
                <TableCell className="font-medium text-primary">{r.policy.policyKey}</TableCell>
                <TableCell className="max-w-xs whitespace-normal">{r.name || '—'}</TableCell>
                <TableCell className="max-w-md whitespace-normal">
                  {r.note || '—'}
                  {r.conditions && <div className="text-muted-foreground">{r.conditions}</div>}
                </TableCell>
                <TableCell className="text-center">
                  <Tick on={r.stackable} />
                </TableCell>
                <TableCell className="text-center">
                  <Tick on={r.dateLimited} />
                </TableCell>
                <TableCell className="text-center">
                  <Tick on={r.timeLimited} />
                </TableCell>
                <TableCell className="text-center">
                  <Tick on={r.weekdayLimited} />
                </TableCell>
                <TableCell className="text-right">{r.minOrder > 0 ? formatVnd(r.minOrder) : '—'}</TableCell>
                <TableCell className="text-center">
                  <Tick on={r.branchLimited} />
                </TableCell>
                <TableCell className="whitespace-nowrap">{r.validity}</TableCell>
                <TableCell className="text-right">{r.policy.version}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </DataTable>
      </PageState>
      <PolicyDetail row={open} onClose={() => setOpen(null)} />
    </PageShell>
  )
}

function PolicyDetail({ row, onClose }: { row: PolicyRow | null; onClose: () => void }) {
  return (
    <Dialog open={row !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent restoreFocus className="sm:max-w-3xl">
        {row && (
          <>
            <DialogHeader>
              <DialogTitle>
                {row.policy.policyKey}
                {row.name ? ` — ${row.name}` : ''}
              </DialogTitle>
              <DialogDescription>
                {row.contract} · bản {row.policy.version}
              </DialogDescription>
            </DialogHeader>
            <div className="flex flex-wrap gap-2">
              <Badge variant="outline">{row.validity}</Badge>
              <Badge variant="outline">{row.scope}</Badge>
              {row.minOrder > 0 && <Badge variant="outline">Hoá đơn từ {formatVnd(row.minOrder)}</Badge>}
              <Badge variant="outline">{row.stackable ? 'Áp dụng đồng thời' : 'Áp riêng'}</Badge>
            </div>
            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
              <dt className="text-muted-foreground">Mô tả</dt>
              <dd>{row.note || '—'}</dd>
              <dt className="text-muted-foreground">Nội dung</dt>
              <dd>{row.description || '—'}</dd>
              <dt className="text-muted-foreground">Điều kiện</dt>
              <dd>{row.conditions || 'Không có'}</dd>
              <dt className="text-muted-foreground">Mã hàng</dt>
              <dd className="break-all">{row.skus.join(', ') || '—'}</dd>
              <dt className="text-muted-foreground">Khuôn luật</dt>
              <dd>{row.policy.ruleContract}</dd>
              <dt className="text-muted-foreground">Băm nội dung</dt>
              <dd className="break-all font-mono text-xs">{row.policy.contentHash}</dd>
            </dl>
            <pre className="max-h-80 overflow-auto rounded-md border bg-muted p-2 text-xs">{JSON.stringify(row.policy.params, null, 2)}</pre>
          </>
        )}
      </DialogContent>
    </Dialog>
  )
}
