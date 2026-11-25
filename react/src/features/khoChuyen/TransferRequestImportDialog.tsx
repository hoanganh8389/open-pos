// [2026-11-25 Võ Hoàng] Hộp "Nhập sản phẩm từ Excel" của form đề nghị chuyển kho (như #poa-import-modal trang cũ) (đóng góp)
import { useId, useState } from 'react'
import { Download, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import type { RequestProduct } from '@/api/deNghi'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { downloadXlsx } from '@/shared/excel'
import { DataTable, EmptyRow, Select } from '@/shared/ui/page'
import { num } from './khoChuyen'
import { IMPORT_TEMPLATE, importStatus, parseImportSheet, resolveImport, type FormLine, type ImportRow } from './requestForm'

type Workbook = { SheetNames: string[]; matrix: (sheet: string) => unknown[][] }
type Status = { text: string; tone: '' | 'error' | 'success' }

async function fileBuffer(file: File): Promise<ArrayBuffer> {
  if (typeof file.arrayBuffer === 'function') return file.arrayBuffer()
  return new Promise((resolve, reject) => {
    const r = new FileReader()
    r.onload = () => resolve(r.result as ArrayBuffer)
    r.onerror = () => reject(r.error ?? new Error('Không đọc được file.'))
    r.readAsArrayBuffer(file)
  })
}

async function readWorkbook(file: File): Promise<Workbook> {
  const XLSX = await import('xlsx')
  const wb = XLSX.read(await fileBuffer(file), { type: 'array', cellDates: false })
  return {
    SheetNames: wb.SheetNames ?? [],
    matrix: (sheet) => (wb.Sheets[sheet] ? XLSX.utils.sheet_to_json<unknown[]>(wb.Sheets[sheet], { header: 1, raw: false, defval: '' }) : []),
  }
}

/**
 * Chỉ nhận dòng có Mã hàng và Số lượng; đơn vị, đơn giá lấy theo danh mục hiện tại. "Đồng ý nhập" đối chiếu mã (khớp chính xác MỘT
 * hàng) và tồn kho (cộng cả SL đang có trên lưới) rồi thêm dòng. Ô "Giữ riêng dòng trùng mã hàng" đi cùng ô "Cho phép trùng mã
 * hàng" của form như trang cũ.
 */
export function TransferRequestImportDialog({
  open,
  onOpenChange,
  allowDuplicates,
  onAllowDuplicatesChange,
  lines,
  search,
  onImport,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  allowDuplicates: boolean
  onAllowDuplicatesChange: (v: boolean) => void
  lines: readonly FormLine[]
  search: (sku: string) => Promise<RequestProduct[]>
  onImport: (lines: FormLine[]) => void
}) {
  const uid = useId()
  const [book, setBook] = useState<Workbook | null>(null)
  const [sheet, setSheet] = useState('')
  const [rows, setRows] = useState<ImportRow[]>([])
  const [status, setStatus] = useState<Status>({ text: 'Tải file để xem trước dữ liệu.', tone: '' })
  const [busy, setBusy] = useState(false)

  function readSheet(wb: Workbook, name: string) {
    setSheet(name)
    const parsed = parseImportSheet(wb.matrix(name))
    setRows(parsed.rows)
    setStatus(parsed.error ? { text: parsed.error, tone: 'error' } : importStatus(parsed.rows))
  }

  async function pickFile(file: File | undefined) {
    setRows([])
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

  async function confirm() {
    setBusy(true)
    setStatus({ text: 'Đang đối chiếu mã hàng và tồn kho...', tone: '' })
    try {
      const added = await resolveImport(rows, lines, allowDuplicates, search)
      onImport(added)
      onOpenChange(false)
      toast.success(`Đã nhập ${added.length} dòng sản phẩm từ Excel.`)
    } catch (e) {
      const msg = e instanceof Error && e.message ? e.message : 'Không thể nhập dữ liệu Excel.'
      setStatus({ text: msg, tone: 'error' })
      toast.error(msg)
    } finally {
      setBusy(false)
    }
  }

  async function template() {
    try {
      await downloadXlsx('mau-nhap-lieu-phieu-dieu-chuyen.xlsx', 'Nhap lieu', IMPORT_TEMPLATE)
    } catch {
      toast.error('Thư viện Excel chưa sẵn sàng, vui lòng tải lại trang.')
    }
  }

  const canConfirm = rows.length > 0 && !rows.some((r) => r.error) && !busy

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-6xl">
        <DialogHeader>
          <DialogTitle>Nhập sản phẩm từ Excel</DialogTitle>
          <DialogDescription>Chỉ nhận dòng có Mã hàng và Số lượng. Đơn vị, đơn giá, CK và thuế lấy theo danh mục hiện tại.</DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 lg:grid-cols-4">
          <aside className="flex flex-col gap-3 rounded-lg border bg-muted/40 p-3">
            <Button type="button" variant="outline" onClick={() => void template()}>
              <Download /> Tải mẫu nhập liệu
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
            <Label className="text-xs font-normal">
              <Checkbox checked={allowDuplicates} onCheckedChange={(v) => onAllowDuplicatesChange(v === true)} /> Giữ riêng dòng trùng mã hàng
            </Label>
            <p aria-live="polite" className={cn('text-xs', status.tone === 'error' ? 'text-destructive' : status.tone === 'success' ? 'text-success' : 'text-muted-foreground')}>
              {status.text}
            </p>
          </aside>
          <DataTable className="lg:col-span-3">
            <TableHeader>
              <TableRow>
                <TableHead>Dòng</TableHead>
                <TableHead>Mã hàng</TableHead>
                <TableHead>Tên hàng</TableHead>
                <TableHead className="text-right">Số lượng</TableHead>
                <TableHead>Đơn vị</TableHead>
                <TableHead className="text-right">Đơn giá</TableHead>
                <TableHead>Ghi chú</TableHead>
                <TableHead>Kiểm tra</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && <EmptyRow colSpan={8}>{book ? 'Chưa có dòng nhập hợp lệ.' : 'Chưa có dữ liệu để xem trước.'}</EmptyRow>}
              {rows.map((r) => (
                <TableRow key={r.row_number} className={cn(r.error && 'bg-destructive/10 text-destructive')}>
                  <TableCell>{r.row_number}</TableCell>
                  <TableCell className="font-medium">{r.sku}</TableCell>
                  <TableCell>{r.name}</TableCell>
                  <TableCell className="text-right">{num(r.quantity)}</TableCell>
                  <TableCell>{r.unit}</TableCell>
                  <TableCell className="text-right">{num(r.unit_price)}</TableCell>
                  <TableCell>{r.note}</TableCell>
                  <TableCell>{r.error || 'Sẵn sàng nhập'}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
        </div>
        <DialogFooter>
          <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
            Hủy bỏ
          </Button>
          <Button type="button" disabled={!canConfirm} onClick={() => void confirm()}>
            {busy && <Loader2 className="animate-spin" />} Đồng ý nhập
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  )
}
