import { request } from '@/api/client'

// NT-BH-011: Excel tồn kho cuối ca (POS cũ có nút này ở chốt ca). Lấy tồn cả cửa hàng của chi nhánh máy đang bán
// (module pos, GET /pos/stock/all), mặt hàng tồn khác 0. Thư viện Excel nạp khi bấm để màn bán không nặng thêm.

export type StockAllRow = { sku: string; name: string; unit: string | null; qty: number }
export type StockAll = { branch: { code: string; name: string }; rows: StockAllRow[] }

export function stockSheetRows(data: StockAll, by: string, at = new Date()): (string | number)[][] {
  const when = at.toLocaleString('vi-VN', { hour12: false })
  const total = data.rows.reduce((s, r) => s + r.qty, 0)
  return [
    ['TỒN KHO CUỐI CA'],
    [`Cửa hàng: ${data.branch.name} (${data.branch.code})`],
    [`Thời điểm: ${when}`],
    [`Người xuất: ${by}`],
    [],
    ['STT', 'Mã hàng', 'Tên hàng', 'ĐVT', 'Số lượng'],
    ...data.rows.map((r, i) => [i + 1, r.sku, r.name, r.unit ?? '', r.qty]),
    ['', '', 'TỔNG CỘNG', '', total],
  ]
}

export async function exportShiftStock(by: string): Promise<number> {
  const { data } = await request<StockAll>('/pos/stock/all')
  const XLSX = await import('xlsx')
  const ws = XLSX.utils.aoa_to_sheet(stockSheetRows(data, by))
  ws['!cols'] = [{ wch: 6 }, { wch: 16 }, { wch: 40 }, { wch: 8 }, { wch: 12 }]
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, 'Tồn kho')
  const stamp = new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '')
  XLSX.writeFile(wb, `ton-kho-cuoi-ca-${data.branch.code}-${stamp}.xlsx`)
  return data.rows.length
}
