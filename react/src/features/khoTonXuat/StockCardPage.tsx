// [2026-11-25 Võ Hoàng] Màn Thẻ kho chi tiết (thay pos-stock-card.php, số liệu sổ kho website như trang cũ) (đóng góp)
import { useLinkedDateRange } from '@/shared/ui/useLinkedDateRange'
import { useMemo, useState } from 'react'
import { useLinkedSearchParams } from '@/shared/ui/useLinkedSearchParams'
import { useCardByWarehouse, useSkuSearch, useStockCard, useStockDoc } from '@/api/hooks/khoTonXuat'
import { khoLabel } from '@/api/khoTheoKho'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { RefreshButton } from '@/shared/ui/actions'
import { ExcelExportButton } from '@/shared/ui/ExcelExportButton'
import { DataTable, DateRange, Empty, EmptyRow, PageShell, Section } from '@/shared/ui/page'
import { ErrorState, LoadingState, PageState } from '@/shared/ui/states'
import { num, stockCardSheetRows, viDateTime } from './khoRows'
import { useStockCardTarget } from './stockCardTarget'
import { useDebounced } from './useDebounced'
import { ketoanLedgerReady } from '@/api/soKhoKetoan'

// Như trang cũ (pos-stock-card.php): chọn MỘT mã (ô tìm mã / tên — không giới hạn vật tư, bán lẻ), khoảng ngày (mặc định hôm nay,
// nút Hôm nay) → mã, tên, ĐVT, tồn đầu / cuối kỳ; bảng từng giao dịch (ngày, phiếu, diễn giải, nhập, xuất, tồn lũy kế) có
// dòng "Tồn đầu kỳ"; bấm một dòng → xem phiếu (loại, ngày, khách, mã HTsoft, ghi chú, dòng hàng); Xuất Excel. Mở từ Sổ kho theo
// mặt hàng (hoặc /pos/stock-card?sku=) thì chọn sẵn mã và tải ngay.

export default function StockCardPage() {
  const today = localBusinessDate()
  const params = useLinkedSearchParams()
  const tabTarget = useStockCardTarget()
  const linkedSku = params.get('sku')
  const target = linkedSku === null ? tabTarget : null
  const [sku, setSku] = useState(() => linkedSku ?? target?.sku ?? '')
  const [text, setText] = useState(sku)
  const [showResults, setShowResults] = useState(false)
  const [range, setRange] = useLinkedDateRange(target?.range ?? { from: today, to: today })
  const [docId, setDocId] = useState<number | null>(null)
  const query = useDebounced(text.trim(), 250)
  const search = useSkuSearch(showResults ? query : '')
  const card = useStockCard({ sku, ...range })
  // [2026-12-17 Võ Hoàng] Tồn đầu / cuối kỳ tách theo kho (chốt 17/12, cách A) — số "Kho bán" khớp tồn màn bán (đóng góp)
  const cardKho = useCardByWarehouse({ sku, ...range })
  const doc = useStockDoc(docId)

  // Sổ kho bấm thêm mã khác khi tab Thẻ kho đang mở: nạp mã mới.
  const [seenSeq, setSeenSeq] = useState(target?.seq ?? 0)
  if (target && target.seq !== seenSeq) {
    setSeenSeq(target.seq)
    setSku(target.sku)
    setText(target.sku)
    if (target.range) setRange(target.range)
    setDocId(null)
    setShowResults(false)
  }

  function pick(next: string, name: string) {
    setSku(next)
    setText(name ? `${next} - ${name}` : next)
    setShowResults(false)
  }

  const data = card.data
  const rows = useMemo(() => data?.rows ?? [], [data])

  async function exportExcel() {
    if (!data) return
    await downloadXlsx(`the-kho-chi-tiet-${sku}-${range.from}-${range.to}-${fileStamp()}.xlsx`, 'Thẻ kho', stockCardSheetRows(data), [6, 17, 18, 40, 10, 10, 12, 12])
  }

  return (
    <PageShell
      title="Thẻ kho chi tiết"
      // [2026-11-28 Võ Hoàng] NT-BH-053: nối kế toán — thẻ kho đọc sổ kho kế toán, chỉ số lượng (đóng góp)
      note={ketoanLedgerReady()
        ? 'Lịch sử nhập / xuất từng chứng từ của một mã hàng + tồn lũy kế, theo sổ kho kế toán (mọi kho của cửa hàng, như MH24).'
        : 'Lịch sử nhập / xuất từng phiếu của một mã hàng + tồn lũy kế. Bấm một dòng để xem phiếu.'}
      actions={
        <>
          <RefreshButton fetching={card.isFetching} onClick={() => sku && void card.refetch()} />
          <ExcelExportButton hasRows={!!data} emptyMessage="Chưa có thẻ kho để xuất." download={exportExcel} />
        </>
      }
      filters={
        <>
          <div className="relative w-full max-w-md">
            <Input
              type="search"
              aria-label="Mã hàng"
              autoComplete="off"
              placeholder="Nhập mã hàng hoặc tên sản phẩm..."
              value={text}
              onChange={(e) => {
                setText(e.target.value)
                setShowResults(e.target.value.trim() !== '')
              }}
            />
            {showResults && query && (
              <div role="listbox" aria-label="Kết quả tìm mã hàng" className="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-lg border bg-popover shadow-lg">
                {search.isLoading && <p className="px-3 py-2 text-sm text-muted-foreground">Đang tìm…</p>}
                {search.data && search.data.rows.length === 0 && <p className="px-3 py-2 text-sm text-muted-foreground">Không tìm thấy sản phẩm.</p>}
                {search.data?.rows.map((r) => (
                  <Button key={r.sku} role="option" aria-selected={r.sku === sku} variant="ghost"
                    className="h-auto w-full flex-col items-start rounded-none border-b px-3 py-2 text-left last:border-0"
                    onClick={() => pick(r.sku, r.name)}>
                    <span className="text-sm font-medium">{r.name}</span>
                    <span className="text-xs text-muted-foreground">Mã: {r.sku} · ĐVT: {r.unit || '-'}{r.qty === undefined ? '' : ` · Tồn: ${num(r.qty)}`}</span>
                  </Button>
                ))}
              </div>
            )}
          </div>
          <DateRange from={range.from} to={range.to} today={today} onChange={(from, to) => setRange({ from, to })} />
          {sku && <span className="ml-auto text-sm text-muted-foreground">Đã chọn: {sku}</span>}
        </>
      }
    >
      {!sku ? (
        <Empty>Chọn mã hàng để xem lịch sử.</Empty>
      ) : (
        <PageState ready={!!data} error={card.error} errorTitle="Không tải được thẻ kho" onRetry={() => void card.refetch()} loadingText="Đang tải...">
          {data && (
            <>
              <Section label="Thông tin mã hàng">
                <div className="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm">
                  <span><span className="text-muted-foreground">Mã hàng:</span> <b>{data.product?.sku || sku}</b></span>
                  <span><span className="text-muted-foreground">Tên:</span> <b>{data.product?.ten}</b></span>
                  <span><span className="text-muted-foreground">ĐVT:</span> <b>{data.product?.dvt}</b></span>
                  <span className="ml-auto"><span className="text-muted-foreground">Tồn đầu kỳ:</span> <b>{num(data.ton_dau)}</b></span>
                  <span><span className="text-muted-foreground">Tồn cuối kỳ{cardKho.data ? ' (mọi kho)' : ''}:</span> <b className="text-primary">{num(data.ton_cuoi)}</b></span>
                </div>
                {cardKho.data && (
                  <div className="mt-2 border-t pt-2 text-sm">
                    <p className="mb-1 text-muted-foreground">Tồn theo kho — bảng phát sinh bên dưới gồm mọi kho của cửa hàng:</p>
                    <ul className="flex flex-wrap gap-x-6 gap-y-1" aria-label="Tồn theo kho">
                      {cardKho.data.rows.map((k) => (
                        <li key={k.kho}>
                          <b>{khoLabel(cardKho.data!.khos, k.kho)}</b> <span className="text-muted-foreground">({k.kho})</span>: đầu kỳ {num(k.ton_dau)} · cuối kỳ{' '}
                          <b className="text-primary">{num(k.ton_cuoi)}</b>
                        </li>
                      ))}
                    </ul>
                  </div>
                )}
              </Section>
              <DataTable>
                <TableHeader>
                  <TableRow>
                    <TableHead className="w-12">STT</TableHead>
                    <TableHead>Ngày</TableHead>
                    <TableHead>Phiếu</TableHead>
                    <TableHead>Diễn giải</TableHead>
                    <TableHead className="text-right">Nhập</TableHead>
                    <TableHead className="text-right">Xuất</TableHead>
                    {/* [2026-11-28 Võ Hoàng] POS chỉ hiện tồn và giá bán — bỏ Thành tiền (tồn × giá) và mọi đơn giá giao dịch (có thể là giá nhập) (đóng góp) */}
                    <TableHead className="text-right">Tồn lũy kế</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {rows.length === 0 ? (
                    <EmptyRow colSpan={7}>Không có giao dịch trong kỳ.</EmptyRow>
                  ) : (
                    <TableRow className="bg-muted/50 text-muted-foreground hover:bg-muted/50">
                      <TableCell />
                      <TableCell colSpan={5} className="italic">Tồn đầu kỳ</TableCell>
                      <TableCell className="text-right font-semibold">{num(data.ton_dau)}</TableCell>
                    </TableRow>
                  )}
                  {rows.map((r, i) => (
                    <TableRow key={`${r.phieu_id}-${i}`} className={r.phieu_id > 0 ? 'cursor-pointer' : undefined}
                      title={r.phieu_id > 0 ? 'Bấm để xem phiếu' : undefined}
                      onClick={() => r.phieu_id > 0 && setDocId(r.phieu_id)}>
                      <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                      <TableCell className="whitespace-nowrap">{viDateTime(r.ngay)}</TableCell>
                      <TableCell className="font-medium text-primary">{r.phieu}</TableCell>
                      <TableCell>{r.dien_giai}</TableCell>
                      <TableCell className="text-right text-success">{r.nhap > 0 ? num(r.nhap) : ''}</TableCell>
                      <TableCell className="text-right text-destructive">{r.xuat > 0 ? num(r.xuat) : ''}</TableCell>
                      <TableCell className="text-right font-semibold">{num(r.ton_luy_ke)}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </DataTable>
            </>
          )}
        </PageState>
      )}

      <Dialog open={docId !== null} onOpenChange={(o) => !o && setDocId(null)}>
        <DialogContent restoreFocus className="max-h-[85vh] overflow-auto sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle>{doc.data ? `Phiếu ${doc.data.code}` : 'Chi tiết phiếu'}</DialogTitle>
          </DialogHeader>
          {doc.isLoading && <LoadingState>Đang tải...</LoadingState>}
          {doc.error && <ErrorState title="Không tải được phiếu." error={doc.error} />}
          {doc.data && (
            <div className="flex flex-col gap-3">
              <div className="space-y-1 text-sm">
                <div><span className="text-muted-foreground">Loại phiếu:</span> <b>{doc.data.type_label}</b></div>
                <div><span className="text-muted-foreground">Ngày:</span> {viDateTime(doc.data.ngay)}</div>
                {(doc.data.khach?.ten || doc.data.khach?.ma) && (
                  <div>
                    <span className="text-muted-foreground">Khách:</span> {doc.data.khach.ten} {doc.data.khach.ma ? `(${doc.data.khach.ma})` : ''}{' '}
                    {doc.data.khach.dt ? `· ${doc.data.khach.dt}` : ''}
                  </div>
                )}
                {doc.data.code_source && <div><span className="text-muted-foreground">Mã HTsoft:</span> <b>{doc.data.code_source}</b></div>}
                {doc.data.note && <div><span className="text-muted-foreground">Ghi chú:</span> {doc.data.note}</div>}
              </div>
              <DataTable>
                <TableHeader>
                  <TableRow>
                    <TableHead>STT</TableHead>
                    <TableHead>Mã hàng</TableHead>
                    <TableHead>Tên hàng</TableHead>
                    <TableHead className="text-right">SL</TableHead>
                    <TableHead>ĐVT CB</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {doc.data.items.length === 0 && <EmptyRow colSpan={5}>Không có dòng hàng.</EmptyRow>}
                  {doc.data.items.map((it, i) => (
                    <TableRow key={`${it.sku}-${i}`}>
                      <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                      <TableCell>{it.sku}</TableCell>
                      <TableCell>{it.ten}</TableCell>
                      <TableCell className="text-right">{num(it.qty)}</TableCell>
                      <TableCell>{it.dvt}</TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </DataTable>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </PageShell>
  )
}
