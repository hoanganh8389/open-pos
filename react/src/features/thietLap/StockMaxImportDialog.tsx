// [2026-11-25 Võ Hoàng] Hộp "Nhập sản phẩm từ Excel" của form tạo phiếu đăng ký max hàng mới (thay #smrExcelModal trang cũ) (đóng góp)
import { useId, useState } from 'react'
import { Download, Loader2 } from 'lucide-react'
import { toast } from 'sonner'
import type { GlobalProduct, SmrShop } from '@/api/thietLap'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { cn } from '@/lib/utils'
import { downloadXlsxBook, readWorkbook, type ReadWorkbook } from '@/shared/excel'
import { DataTable, EmptyRow, Select } from '@/shared/ui/page'
import { nwTemplateSheets, parseNwProductSheet, parseNwShopSheet, resolveNwImport, shopSheetName, type NwImportRow } from './stockMaxExcel'
import { money } from './thietLap'

type Status = { text: string; tone: '' | 'error' | 'success' }
export type NwImported = { rows: NwImportRow[]; shopIds: number[] | null }

/**
 * Đọc file trong trình duyệt → xem trước từng dòng (lỗi tô đỏ) → "Đồng ý nhập" thêm sản phẩm vào phiếu đang soạn (và chọn shop theo
 * sheet "Shop" nếu có). Không ghi gì lên máy chủ — bấm "Tạo phiếu" mới lưu qua REST tạo phiếu sẵn có.
 */
export function StockMaxImportDialog({
  open,
  onOpenChange,
  shops,
  search,
  onImport,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  shops: readonly SmrShop[]
  search: (sku: string) => Promise<GlobalProduct[]>
  onImport: (data: NwImported) => void
}) {
  const uid = useId()
  const [book, setBook] = useState<ReadWorkbook | null>(null)
  const [sheet, setSheet] = useState('')
  const [rows, setRows] = useState<NwImportRow[]>([])
  const [shopPick, setShopPick] = useState<{ ids: number[]; errors: string[] } | null>(null)
  const [status, setStatus] = useState<Status>({ text: 'Tải file để xem trước dữ liệu.', tone: '' })
  const [busy, setBusy] = useState(false)

  async function readSheet(wb: ReadWorkbook, name: string) {
    setSheet(name)
    setRows([])
    const parsed = parseNwProductSheet(wb.matrix(name))
    const shopName = shopSheetName(wb.SheetNames)
    const pick = parseNwShopSheet(shopName && shopName !== name ? wb.matrix(shopName) : null, shops)
    setShopPick(pick)
    if (parsed.error) return setStatus({ text: parsed.error, tone: 'error' })
    setBusy(true)
    setStatus({ text: 'Đang đối chiếu SKU global...', tone: '' })
    try {
      const resolved = await resolveNwImport(parsed.rows, search)
      setRows(resolved)
      const bad = resolved.filter((r) => r.errors.length).length + (pick?.errors.length ?? 0)
      setStatus(
        bad
          ? { text: `${resolved.length - resolved.filter((r) => r.errors.length).length}/${resolved.length} dòng hợp lệ. File còn lỗi — sửa Excel rồi chọn lại file.`, tone: 'error' }
          : { text: `${resolved.length}/${resolved.length} dòng hợp lệ, có thể nhập vào phiếu.`, tone: 'success' },
      )
    } finally {
      setBusy(false)
    }
  }

  async function pickFile(file: File | undefined) {
    setRows([])
    setShopPick(null)
    if (!file) return
    try {
      setStatus({ text: 'Đang đọc file Excel...', tone: '' })
      const wb = await readWorkbook(file)
      if (!wb.SheetNames.length) throw new Error('File Excel không có sheet dữ liệu.')
      setBook(wb)
      const first = wb.SheetNames.find((n) => n !== shopSheetName(wb.SheetNames)) ?? wb.SheetNames[0]!
      await readSheet(wb, first)
    } catch (e) {
      setBook(null)
      setSheet('')
      setStatus({ text: e instanceof Error && e.message ? e.message : 'Không thể đọc file Excel.', tone: 'error' })
    }
  }

  async function template() {
    try {
      await downloadXlsxBook('mau-nhap-san-pham-dang-ky-max.xlsx', nwTemplateSheets(shops))
    } catch {
      toast.error('Thư viện Excel chưa sẵn sàng, vui lòng tải lại trang.')
    }
  }

  function confirm() {
    onImport({ rows, shopIds: shopPick ? shopPick.ids : null })
    onOpenChange(false)
    setRows([])
    setBook(null)
    setShopPick(null)
    setStatus({ text: 'Tải file để xem trước dữ liệu.', tone: '' })
    toast.success(`Đã nhập ${rows.length} sản phẩm vào phiếu`)
  }

  const canConfirm = rows.length > 0 && !rows.some((r) => r.errors.length) && !shopPick?.errors.length && !busy

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-6xl">
        <DialogHeader>
          <DialogTitle>Nhập sản phẩm từ Excel</DialogTitle>
          <DialogDescription>
            Sheet sản phẩm: Tên hàng và URL hình ảnh bắt buộc (có Mã SKU global thì lấy tên, ảnh, giá của sản phẩm global). Sheet "Shop"
            (không bắt buộc): đánh x cột Chọn để chọn shop. Max từng shop nhập ở bước Rà soát sau khi tạo phiếu.
          </DialogDescription>
        </DialogHeader>
        <div className="grid gap-3 lg:grid-cols-4">
          <aside className="flex flex-col gap-3 rounded-lg border bg-muted/40 p-3">
            <Button type="button" variant="outline" onClick={() => void template()}>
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
              <Label htmlFor={`${uid}-sheet`}>Sheet sản phẩm</Label>
              <Select id={`${uid}-sheet`} className="w-full" disabled={!book || busy} value={sheet} onChange={(e) => book && void readSheet(book, e.target.value)}>
                {(book?.SheetNames ?? []).map((n) => (
                  <option key={n} value={n}>
                    {n}
                  </option>
                ))}
              </Select>
            </div>
            {shopPick && (
              <div className="text-xs">
                <p>Shop chọn từ file: <b>{shopPick.ids.length}</b></p>
                {shopPick.errors.map((e) => (
                  <p key={e} className="text-destructive">{e}</p>
                ))}
              </div>
            )}
            <p aria-live="polite" className={cn('text-xs', status.tone === 'error' ? 'text-destructive' : status.tone === 'success' ? 'text-success' : 'text-muted-foreground')}>
              {busy && <Loader2 className="mr-1 inline size-3 animate-spin" />}
              {status.text}
            </p>
          </aside>
          <DataTable className="lg:col-span-3">
            <TableHeader>
              <TableRow>
                <TableHead>Dòng</TableHead>
                <TableHead>Mã SKU</TableHead>
                <TableHead>Tên hàng</TableHead>
                <TableHead>Hình ảnh</TableHead>
                <TableHead className="text-right">Giá bán lẻ đề xuất</TableHead>
                <TableHead>Barcode NCC</TableHead>
                <TableHead>Kiểm tra</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {rows.length === 0 && <EmptyRow colSpan={7}>{book ? 'Chưa có dòng nhập hợp lệ.' : 'Chưa có dữ liệu để xem trước.'}</EmptyRow>}
              {rows.map((r) => (
                <TableRow key={r.row_number} className={cn(r.errors.length > 0 && 'bg-destructive/10 text-destructive')}>
                  <TableCell>{r.row_number}</TableCell>
                  <TableCell>{r.product_sku || '-'}</TableCell>
                  <TableCell className="max-w-xs whitespace-normal">{r.product_name}</TableCell>
                  <TableCell>{r.thumbnail_url ? <img src={r.thumbnail_url} alt="" className="size-10 rounded object-cover" /> : '-'}</TableCell>
                  <TableCell className="text-right">{money(r.suggested_price) || '-'}</TableCell>
                  <TableCell>{r.supplier_barcode || '-'}</TableCell>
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
