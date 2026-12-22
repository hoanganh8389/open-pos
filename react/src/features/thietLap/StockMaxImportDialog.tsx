// [2026-11-25 Võ Hoàng] Hộp "Nhập từ Excel" của 2 màn đăng ký max (thay #smrExcelModal trang cũ) — điền dòng phiếu MH17 đang soạn (đóng góp)
import { useId, useState } from 'react'
import { Download } from 'lucide-react'
import { toast } from 'sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { downloadXlsxBook, readWorkbook, type ReadWorkbook, type SheetSpec } from '@/shared/excel'
import { DataTable, EmptyRow, Select } from '@/shared/ui/page'
import type { ImportResult, ImportRow } from './maxRequest'

type Status = { text: string; tone: '' | 'error' | 'success' }
const IDLE: Status = { text: 'Tải file để xem trước dữ liệu.', tone: '' }

/**
 * Đọc file trong trình duyệt → xem trước từng dòng (lỗi tô đỏ, chặn nhập) → "Đồng ý nhập" đưa dòng vào phiếu đang soạn. Không ghi gì
 * lên máy chủ — bấm "Lưu nháp" / "Gửi duyệt" mới gửi phiếu sang MH17 của kế toán.
 */
export function StockMaxImportDialog({
  open,
  onOpenChange,
  description,
  templateName,
  template,
  parse,
  onImport,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  description: string
  templateName: string
  template: () => SheetSpec[]
  parse: (m: unknown[][]) => ImportResult
  onImport: (rows: ImportRow[]) => void
}) {
  const uid = useId()
  const [book, setBook] = useState<ReadWorkbook | null>(null)
  const [sheet, setSheet] = useState('')
  const [res, setRes] = useState<ImportResult | null>(null)
  const [status, setStatus] = useState<Status>(IDLE)

  function readSheet(wb: ReadWorkbook, name: string) {
    setSheet(name)
    const r = parse(wb.matrix(name))
    setRes(r)
    if (r.error) return setStatus({ text: r.error, tone: 'error' })
    const bad = r.rows.filter((x) => x.errors.length).length
    setStatus(
      bad
        ? { text: `${r.rows.length - bad}/${r.rows.length} dòng hợp lệ. File còn lỗi — sửa Excel rồi chọn lại file.`, tone: 'error' }
        : { text: `${r.rows.length}/${r.rows.length} dòng hợp lệ, có thể nhập vào phiếu.`, tone: 'success' },
    )
  }

  async function pickFile(file: File | undefined) {
    setRes(null)
    if (!file) return
    try {
      setStatus({ text: 'Đang đọc file Excel...', tone: '' })
      const wb = await readWorkbook(file)
      if (!wb.SheetNames.length) throw new Error('File Excel không có sheet dữ liệu.')
      setBook(wb)
      readSheet(wb, wb.SheetNames[0]!)
    } catch (e) {
      setBook(null)
      setSheet('')
      setStatus({ text: e instanceof Error && e.message ? e.message : 'Không thể đọc file Excel.', tone: 'error' })
    }
  }

  async function downloadTemplate() {
    try {
      await downloadXlsxBook(templateName, template())
    } catch {
      toast.error('Thư viện Excel chưa sẵn sàng, vui lòng tải lại trang.')
    }
  }

  const rows = res?.rows ?? []
  const canConfirm = rows.length > 0 && !res?.error && !rows.some((r) => r.errors.length)

  function confirm() {
    onImport(rows)
    onOpenChange(false)
    setRes(null)
    setBook(null)
    setStatus(IDLE)
    toast.success(`Đã nhập ${rows.length} dòng vào phiếu`)
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent restoreFocus className="max-h-[90vh] overflow-y-auto sm:max-w-5xl">
        <DialogHeader>
          <DialogTitle>Nhập từ Excel</DialogTitle>
          <DialogDescription>{description}</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 lg:grid-cols-4">
          <aside className="flex flex-col gap-3 rounded-lg border bg-muted/40 p-3">
            <Button type="button" variant="outline" onClick={() => void downloadTemplate()}>
              <Download /> Tải mẫu Excel
            </Button>
            <div className="flex flex-col gap-1">
              <Label htmlFor={`${uid}-file`}>Chọn file Excel</Label>
              <Input
                id={`${uid}-file`}
                type="file"
                accept=".xls,.xlsx,.csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                onChange={(e) => void pickFile(e.target.files?.[0])}
              />
            </div>
            <div className="flex flex-col gap-1">
              <Label htmlFor={`${uid}-sheet`}>Sheet dữ liệu</Label>
              <Select id={`${uid}-sheet`} className="w-full" disabled={!book} value={sheet} onChange={(e) => book && readSheet(book, e.target.value)}>
                {(book?.SheetNames ?? []).map((n) => (
                  <option key={n} value={n}>
                    {n}
                  </option>
                ))}
              </Select>
            </div>
            <p aria-live="polite" className={cn('text-xs', status.tone === 'error' ? 'text-destructive' : status.tone === 'success' ? 'text-success' : 'text-muted-foreground')}>
              {status.text}
            </p>
          </aside>
          <DataTable className="lg:col-span-3">
            <TableHeader>
              <TableRow>
                <TableHead>Dòng</TableHead>
                {(res?.headers ?? []).map((h) => (
                  <TableHead key={h}>{h}</TableHead>
                ))}
                <TableHead>Kiểm tra</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && <EmptyRow colSpan={(res?.headers.length ?? 0) + 2}>{book ? 'Chưa có dòng nhập hợp lệ.' : 'Chưa có dữ liệu để xem trước.'}</EmptyRow>}
              {rows.map((r) => (
                <TableRow key={r.row_number} className={cn(r.errors.length > 0 && 'bg-destructive/10 text-destructive')}>
                  <TableCell>{r.row_number}</TableCell>
                  {r.cells.map((c, i) => (
                    <TableCell key={i} className="max-w-xs whitespace-normal">{c || '-'}</TableCell>
                  ))}
                  <TableCell className="whitespace-normal">{r.errors.length ? r.errors.join('; ') : 'OK'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Hủy bỏ
          </Button>
          <Button type="button" disabled={!canConfirm} onClick={confirm}>
            Đồng ý nhập
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
