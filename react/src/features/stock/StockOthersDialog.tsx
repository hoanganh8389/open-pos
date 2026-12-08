// [2026-12-08 09:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-106: hộp "Tồn cửa hàng cùng vùng" — bấm SL tồn của dòng hàng (BH17 bật tính năng) (đóng góp)
import { useStockOthers } from '@/api/stockOthers'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { PageState } from '@/shared/ui/states'

// Chỉ số lượng (ĐVT nhỏ nhất), kho bán mặc định của từng cửa hàng; cửa hàng còn hàng xếp trước. Không có giá vốn.

export type StockOthersTarget = { sku: string; name: string; unit: string }

export function StockOthersDialog({ target, onClose }: { target: StockOthersTarget | null; onClose: () => void }) {
  const q = useStockOthers(target?.sku ?? null)
  const rows = (q.data?.shops ?? [])
    .map((s) => ({ code: s.branch, name: s.branchName, qty: s.stock.find((x) => x.sku === target?.sku)?.available ?? 0 }))
    .sort((a, b) => b.qty - a.qty || a.code.localeCompare(b.code))
  return (
    <Dialog open={!!target} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Tồn cửa hàng cùng vùng</DialogTitle>
          <DialogDescription>
            <span className="font-mono">{target?.sku}</span> · {target?.name}
            {q.data?.region ? ` · vùng ${q.data.region}` : ''}
          </DialogDescription>
        </DialogHeader>
        <PageState
          ready={!!q.data}
          error={q.error}
          errorTitle="Không tải được tồn cửa hàng khác"
          onRetry={() => void q.refetch()}
          empty={!rows.length}
          emptyText="Cửa hàng này chưa thuộc vùng nào, hoặc vùng không có cửa hàng khác."
        >
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b text-left text-muted-foreground">
                <th className="py-1">Cửa hàng</th>
                <th className="py-1 text-right">Tồn ({target?.unit || 'ĐVT nhỏ nhất'})</th>
              </tr>
            </thead>
            <tbody>
              {rows.map((r) => (
                <tr key={r.code} className="border-b last:border-0">
                  <td className="py-1">
                    <span className="font-mono">{r.code}</span> {r.name}
                  </td>
                  <td className={r.qty > 0 ? 'py-1 text-right font-semibold' : 'py-1 text-right text-muted-foreground'}>{r.qty.toLocaleString('vi-VN')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </PageState>
      </DialogContent>
    </Dialog>
  )
}
