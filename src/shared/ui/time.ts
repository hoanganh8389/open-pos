/** Giờ:phút ngày/tháng theo giờ máy. */
export function shortTime(iso: string): string {
  return new Date(iso).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit' })
}
