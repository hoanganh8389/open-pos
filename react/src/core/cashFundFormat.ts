/** Số tiền kiểu trang cũ: làm tròn, chấm nghìn (12.000). */
export const fmtMoney = (v: unknown) => Math.round(Number(v) || 0).toLocaleString('vi-VN')
