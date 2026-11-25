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

// [2026-11-25 Võ Hoàng] Tệp nhiều sheet (vd chi tiết phiếu + nhật ký) và đọc tệp Excel người dùng chọn — dùng chung các màn nhập / xuất.
export type SheetSpec = { name: string; rows: SheetCell[][]; widths?: number[] }
export async function downloadXlsxBook(fileName: string, sheets: SheetSpec[]): Promise<void> {
  const XLSX = await import('xlsx')
  const wb = XLSX.utils.book_new()
  for (const s of sheets) {
    const ws = XLSX.utils.aoa_to_sheet(s.rows)
    if (s.widths) ws['!cols'] = s.widths.map((wch) => ({ wch }))
    XLSX.utils.book_append_sheet(wb, ws, s.name.slice(0, 31))
  }
  XLSX.writeFile(wb, fileName)
}

export type ReadWorkbook = { SheetNames: string[]; matrix: (sheet: string) => unknown[][] }

async function fileBuffer(file: File): Promise<ArrayBuffer> {
  if (typeof file.arrayBuffer === 'function') return file.arrayBuffer()
  return new Promise((resolve, reject) => {
    const r = new FileReader()
    r.onload = () => resolve(r.result as ArrayBuffer)
    r.onerror = () => reject(r.error ?? new Error('Không đọc được file.'))
    r.readAsArrayBuffer(file)
  })
}

/** Đọc tệp Excel / CSV trong trình duyệt: tên sheet + bảng giá trị (chuỗi như ô hiển thị, ô trống = ''). */
export async function readWorkbook(file: File): Promise<ReadWorkbook> {
  const XLSX = await import('xlsx')
  const wb = XLSX.read(await fileBuffer(file), { type: 'array', cellDates: false })
  return {
    SheetNames: wb.SheetNames ?? [],
    matrix: (sheet) => (wb.Sheets[sheet] ? XLSX.utils.sheet_to_json<unknown[]>(wb.Sheets[sheet], { header: 1, raw: false, defval: '' }) : []),
  }
}
