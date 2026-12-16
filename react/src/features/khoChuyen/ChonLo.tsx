// [2026-12-17 10:00 AM Võ Hoàng] NGHIEM-THU — NT-BH-131 (chốt 16/12 phương án B): ô Lô của dòng đề nghị — mặc định tự lấy lô hạn gần trước; nút Chọn lô
//   mở danh sách lô đang còn tồn của shop (số lô, hạn dùng, tồn). Không gõ tay số lô / hạn dùng (đóng góp)
import { useState } from 'react'
import type { LoTon } from '@/api/deNghiKetoan'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { DataTable } from '@/shared/ui/page'
import { num } from './khoChuyen'

/** dd/mm/yyyy từ yyyy-mm-dd; không hạn → "không hạn". */
export const hsd = (d: string | null | undefined) => (d ? d.split('-').reverse().join('/') : 'không hạn')
export const nhanLo = (l: Pick<LoTon, 'lotNo' | 'expDate'>) => `${l.lotNo || '(không số lô)'} · HSD ${hsd(l.expDate)}`

type Props = {
  sku: string
  name: string
  /** Lô còn tồn của mã (hạn gần trước); undefined = đang tải / chưa nối kế toán. */
  lots: LoTon[] | undefined
  value: { lot_no: string; exp_date: string }
  onChange: (v: { lot_no: string; exp_date: string }) => void
  label: string
}

export function LoCell({ sku, name, lots, value, onChange, label }: Props) {
  const [open, setOpen] = useState(false)
  const chon = value.lot_no ? lots?.find((l) => l.lotNo.toUpperCase() === value.lot_no.toUpperCase()) : undefined
  const tuDong = lots?.[0]
  const coLo = !!lots?.length
  return (
    <div className="flex items-center gap-1.5">
      <span className="min-w-0 flex-1 truncate text-sm" data-testid="lo-cell" title={value.lot_no ? 'Lô đã chọn' : 'Tự động lấy lô hạn gần trước khi chuyển kho'}>
        {value.lot_no
          ? nhanLo({ lotNo: value.lot_no, expDate: chon?.expDate ?? (value.exp_date || null) })
          : <span className="text-muted-foreground">Tự động{tuDong ? ` — ${nhanLo(tuDong)}` : ''}</span>}
      </span>
      <Button type="button" size="sm" variant="outline" aria-label={label} disabled={!coLo}
        title={coLo ? 'Chọn lô trong các lô đang còn tồn của shop' : 'Chưa có lô nào còn tồn (hoặc máy chưa nối kế toán) — để Tự động'}
        onClick={() => setOpen(true)}>
        Chọn lô
      </Button>
      {value.lot_no && (
        <Button type="button" size="sm" variant="ghost" aria-label={`Bỏ chọn lô ${sku}`} title="Bỏ lô đã chọn — về Tự động (hạn gần trước)" onClick={() => onChange({ lot_no: '', exp_date: '' })}>
          Bỏ
        </Button>
      )}
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>Chọn lô — {sku} {name}</DialogTitle>
          </DialogHeader>
          <DataTable framed={false} className="max-h-[50vh]">
            <TableHeader>
              <TableRow>
                <TableHead>Số lô</TableHead>
                <TableHead>Hạn dùng</TableHead>
                <TableHead className="text-right">Tồn</TableHead>
                <TableHead className="w-20" />
              </TableRow>
            </TableHeader>
            <TableBody>
              {(lots ?? []).map((l, i) => (
                <TableRow key={`${l.lotNo}|${l.expDate ?? ''}`}>
                  <TableCell>{l.lotNo || '(không số lô)'}{i === 0 && <span className="ml-1 text-xs text-muted-foreground">(hạn gần nhất)</span>}</TableCell>
                  <TableCell>{hsd(l.expDate)}</TableCell>
                  <TableCell className="text-right font-semibold">{num(l.qty)}</TableCell>
                  <TableCell>
                    <Button type="button" size="sm" disabled={!l.lotNo} title={l.lotNo ? undefined : 'Lô không số lô — để Tự động'}
                      onClick={() => { onChange({ lot_no: l.lotNo, exp_date: l.expDate ?? '' }); setOpen(false) }}>
                      Chọn
                    </Button>
                  </TableCell>
                </TableRow>
              ))}
            </TableBody>
          </DataTable>
          <p className="text-xs text-muted-foreground">Không chọn lô: khi chuyển kho phần mềm tự lấy lô hạn gần trước. Tồn theo đơn vị nhỏ nhất.</p>
        </DialogContent>
      </Dialog>
    </div>
  )
}
