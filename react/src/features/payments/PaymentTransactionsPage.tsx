// [2026-11-25 Võ Hoàng] Màn "Quản lý giao dịch thanh toán" thay trang pos-vietinbank-transactions (tab ghim của máy bán) (đóng góp)
import { useState } from 'react'
import { ChevronLeft, ChevronRight, ChevronsLeft, ChevronsRight, ExternalLink, FileSpreadsheet, RefreshCw, Search } from 'lucide-react'
import { toast } from 'sonner'
import { formatVnd } from '@tgs/pos-core'
import { ApiError } from '@/api/client'
import { usePaymentTransactions } from '@/api/hooks/wpBackoffice'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { localBusinessDate } from '@/features/checkout/checkout'
import { downloadXlsx, fileStamp } from '@/shared/excel'
import { DateRange, Empty, PageShell, Select } from '@/shared/ui/page'
import { amountText, pageCount, pageTotal, pageWindow, PAGE_SIZES, transactionDetailUrl, transactionSheetRows, vtbStatus } from './transactions'

// Giống trang cũ: lọc theo khoảng ngày (mặc định hôm nay, không quá hôm nay), số dòng / trang, máy chủ phân trang; chân bảng cộng
// tiền các dòng của trang; "Chi tiết" mở giao dịch trên cổng merchant VietinBank; Xuất Excel đúng các dòng đang xem.

const COLS = 13

export default function PaymentTransactionsPage() {
  const today = localBusinessDate()
  const [draft, setDraft] = useState({ from: today, to: today })
  const [q, setQ] = useState({ from: today, to: today, page: 0, size: 50 })
  const list = usePaymentTransactions(q)
  const rows = list.data?.rows ?? []
  const total = list.data?.total ?? 0
  const size = list.data?.size ?? q.size
  const current = list.data?.page ?? q.page
  const pages = pageCount(total, size)
  const badRange = draft.from > draft.to
  const error = list.error instanceof ApiError ? list.error.message : list.error ? 'Không tải được danh sách giao dịch.' : ''

  function search() {
    if (badRange) return
    setQ((x) => ({ ...x, ...draft, page: 0 }))
  }

  function refresh() {
    if (q.from === draft.from && q.to === draft.to && q.page === 0) void list.refetch()
    else search()
  }

  async function exportExcel() {
    if (!rows.length) return toast.info('Không có giao dịch nào để xuất.')
    try {
      await downloadXlsx(`giao-dich-vietinbank-${q.from}-${q.to}-${fileStamp()}.xlsx`, 'Giao dịch', transactionSheetRows(rows), [6, 20, 13, 18, 24, 18, 18, 18, 16, 16, 40, 12])
    } catch {
      toast.error('Không xuất được Excel.')
    }
  }

  return (
    <PageShell
      title="Quản lý giao dịch thanh toán"
      actions={
        <>
          <DateRange from={draft.from} to={draft.to} onChange={(from, to) => setDraft({ from: from > today ? today : from, to: to > today ? today : to })} />
          <Select aria-label="Số dòng / trang" value={q.size} onChange={(e) => setQ((x) => ({ ...x, size: Number(e.target.value), page: 0 }))}>
            {PAGE_SIZES.map((n) => (
              <option key={n} value={n}>
                {n} dòng / trang
              </option>
            ))}
          </Select>
          <Button size="sm" onClick={search} disabled={badRange || list.isFetching}>
            <Search /> {list.isFetching ? 'Đang tải…' : 'Tìm kiếm'}
          </Button>
          <Button size="sm" variant="outline" onClick={refresh} disabled={list.isFetching}>
            <RefreshCw /> Làm mới
          </Button>
          <Button size="sm" variant="outline" onClick={() => void exportExcel()}>
            <FileSpreadsheet /> Xuất Excel
          </Button>
        </>
      }
    >
      <div className="flex flex-wrap items-center gap-3 text-sm" role="status" aria-live="polite">
        {badRange ? (
          <span className="text-destructive">"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".</span>
        ) : error ? (
          <span className="text-destructive">{error}</span>
        ) : list.isPending ? (
          <span className="text-muted-foreground">Đang tải danh sách giao dịch…</span>
        ) : (
          <span>
            Tổng: <strong>{total.toLocaleString('vi-VN')}</strong> giao dịch — Trang {current + 1} / {pages}
          </span>
        )}
        <Pager current={current} total={total} size={size} disabled={list.isFetching} onPage={(page) => setQ((x) => ({ ...x, page }))} />
      </div>

      {list.data && rows.length === 0 ? (
        <Empty>Không có giao dịch nào trong khoảng này.</Empty>
      ) : (
        <div className="overflow-auto rounded-lg border bg-card">
          <Table className="text-dense">
            <TableHeader>
              <TableRow>
                <TableHead className="w-12 text-center">STT</TableHead>
                <TableHead>Thời gian giao dịch</TableHead>
                <TableHead className="text-right">Số tiền</TableHead>
                <TableHead>Mã giao dịch</TableHead>
                <TableHead>Thông tin khách hàng</TableHead>
                <TableHead>Số TK / Số thẻ</TableHead>
                <TableHead>Mã định danh tài khoản</TableHead>
                <TableHead>Tên Chi nhánh</TableHead>
                <TableHead>Tên Điểm bán</TableHead>
                <TableHead>Phương thức</TableHead>
                <TableHead>Nội dung giao dịch</TableHead>
                <TableHead className="text-center">Trạng thái</TableHead>
                <TableHead className="text-center">Chi tiết</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {!list.data && (
                <TableRow>
                  <TableCell colSpan={COLS} className="py-6 text-center text-muted-foreground">
                    {error || 'Đang tải dữ liệu…'}
                  </TableCell>
                </TableRow>
              )}
              {rows.map((r, i) => {
                const st = vtbStatus(r.status)
                return (
                  <TableRow key={`${String(r.id ?? '')}-${i}`}>
                    <TableCell className="text-center">{current * size + i + 1}</TableCell>
                    <TableCell className="whitespace-nowrap">{String(r.tranTime ?? '')}</TableCell>
                    <TableCell className="text-right">{amountText(r.amount)}</TableCell>
                    <TableCell className="font-mono text-xs">{String(r.transactionNumber ?? '')}</TableCell>
                    <TableCell>{String(r.reqCardName ?? '')}</TableCell>
                    <TableCell>{String(r.reqCardNo ?? '')}</TableCell>
                    <TableCell className="font-mono text-xs">{String(r.virtualAccount ?? '')}</TableCell>
                    <TableCell>{String(r.branchInfoName ?? '')}</TableCell>
                    <TableCell>{String(r.terminalInfoName ?? '')}</TableCell>
                    <TableCell>{String(r.methodInfoName ?? '')}</TableCell>
                    <TableCell className="max-w-72 truncate" title={String(r.transactionDescription ?? '')}>
                      {String(r.transactionDescription ?? '')}
                    </TableCell>
                    <TableCell className="text-center">
                      {st.tone !== 'none' && (
                        <Badge variant={st.tone === 'ok' ? 'secondary' : 'destructive'} className={st.tone === 'ok' ? 'text-success' : undefined} title={st.title}>
                          {st.label}
                        </Badge>
                      )}
                    </TableCell>
                    <TableCell className="text-center">
                      <Button size="xs" variant="link" asChild>
                        <a href={transactionDetailUrl(r.id)} target="_blank" rel="noopener noreferrer">
                          Chi tiết <ExternalLink />
                        </a>
                      </Button>
                    </TableCell>
                  </TableRow>
                )
              })}
            </TableBody>
            {rows.length > 0 && (
              <TableFooter>
                <TableRow>
                  <TableCell className="text-center">{rows.length.toLocaleString('vi-VN')}</TableCell>
                  <TableCell>Tổng trang này</TableCell>
                  <TableCell className="text-right text-success">{formatVnd(pageTotal(rows))}</TableCell>
                  <TableCell colSpan={COLS - 3} />
                </TableRow>
              </TableFooter>
            )}
          </Table>
        </div>
      )}
    </PageShell>
  )
}

function Pager({ current, total, size, disabled, onPage }: { current: number; total: number; size: number; disabled: boolean; onPage: (page: number) => void }) {
  const items = pageWindow(current, total, size)
  if (!items.length) return null
  const last = pageCount(total, size) - 1
  return (
    <nav aria-label="Phân trang" className="ml-auto flex flex-wrap items-center gap-1">
      <Button size="icon-xs" variant="outline" aria-label="Trang đầu" disabled={disabled || current === 0} onClick={() => onPage(0)}>
        <ChevronsLeft />
      </Button>
      <Button size="icon-xs" variant="outline" aria-label="Trang trước" disabled={disabled || current === 0} onClick={() => onPage(current - 1)}>
        <ChevronLeft />
      </Button>
      {items.map((p, i) =>
        p === 'gap' ? (
          <span key={`gap-${i}`} className="px-1 text-muted-foreground">
            …
          </span>
        ) : (
          <Button key={p} size="xs" variant={p === current ? 'default' : 'outline'} aria-current={p === current ? 'page' : undefined} disabled={disabled} onClick={() => p !== current && onPage(p)}>
            {p + 1}
          </Button>
        ),
      )}
      <Button size="icon-xs" variant="outline" aria-label="Trang sau" disabled={disabled || current >= last} onClick={() => onPage(current + 1)}>
        <ChevronRight />
      </Button>
      <Button size="icon-xs" variant="outline" aria-label="Trang cuối" disabled={disabled || current >= last} onClick={() => onPage(last)}>
        <ChevronsRight />
      </Button>
    </nav>
  )
}
