import qrcode from 'qrcode-generator'

// [2026-12-01 Võ Hoàng] NT-BH-078 — QR trên bill dẫn tới trang xem / tải PDF hoá đơn điện tử đã phát hành (trang trên website shop,
// plugin tgs-viettel-invoice: /hoa-don/?d=<mã>). Mã trong QR là mã đơn PG (UUIDv7: 74 bit ngẫu nhiên, không đoán được, không phải
// số phiếu tuần tự) viết liền 32 ký tự cho QR thưa, dễ quét trên giấy nhiệt. Khách còn phải gõ tổng tiền bill mới mở được.
// Vẽ QR bằng qrcode-generator (MIT, không phụ thuộc gói khác, chạy không cần mạng) ra SVG nhúng thẳng vào bill.

/** Mã tra của đơn: UUID bỏ gạch, chữ thường. Không phải UUID → null (không in QR). */
export function einvoiceLookupCode(orderId: string): string | null {
  const hex = orderId.replace(/-/g, '').toLowerCase()
  return /^[0-9a-f]{32}$/.test(hex) ? hex : null
}

/** Đường dẫn trong QR: `<trang hoá đơn của shop>?d=<mã>`. Thiếu trang / mã → null. */
export function einvoiceLookupLink(pageUrl: string | undefined, orderId: string): string | null {
  const code = einvoiceLookupCode(orderId)
  if (!pageUrl || !code) return null
  return `${pageUrl}${pageUrl.includes('?') ? '&' : '?'}d=${code}`
}

/** SVG của mã QR (mức sửa lỗi M, lề 2 ô), co giãn theo khung chứa. Ô đen vẽ một path cho nhẹ. `label`: chữ cho trình đọc màn hình. */
// [2026-12-24 04:40 PM Võ Hoàng] NGHIEM-THU — NT-BH-137: thêm nhãn để dùng cho QR chuyển khoản trên bill (đóng góp)
export function qrSvg(text: string, label = 'Mã QR xem hoá đơn điện tử'): string {
  const qr = qrcode(0, 'M')
  qr.addData(text, 'Byte')
  qr.make()
  const n = qr.getModuleCount()
  const margin = 2
  const size = n + margin * 2
  let d = ''
  for (let r = 0; r < n; r++) {
    for (let c = 0; c < n; c++) {
      if (qr.isDark(r, c)) d += `M${c + margin} ${r + margin}h1v1h-1z`
    }
  }
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${size} ${size}" shape-rendering="crispEdges" role="img" aria-label="${label.replace(/[&<>"]/g, '')}"><rect width="${size}" height="${size}" fill="white"/><path d="${d}" fill="black"/></svg>`
}
