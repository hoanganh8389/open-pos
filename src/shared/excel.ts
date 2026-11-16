// Xuất Excel từ bảng đang lọc (POS cũ: nút "Xuất Excel" của bảng lưới). Thư viện nạp khi bấm để màn bán không nặng thêm.

export type SheetCell = string | number
export async function downloadXlsx(fileName: string, sheetName: string, rows: SheetCell[][], widths?: number[]): Promise<void> {
  const XLSX = await import('xlsx')
  const ws = XLSX.utils.aoa_to_sheet(rows)
  if (widths) ws['!cols'] = widths.map((wch) => ({ wch }))
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, sheetName)
  XLSX.writeFile(wb, fileName)
}

/** Dấu thời gian cho tên tệp: 202611160905. */
export const fileStamp = (at = new Date()) => {
  const p = (n: number) => String(n).padStart(2, '0')
  return `${at.getFullYear()}${p(at.getMonth() + 1)}${p(at.getDate())}${p(at.getHours())}${p(at.getMinutes())}`
}
