// [2026-12-04 Võ Hoàng] Lớp hiệu ứng động của giao diện theo dịp — xem hieuUng.ts (đóng góp)

/** Lớp động đặt làm con đầu của khung màn bán (nằm sau panel, không nhận chuột / chạm). */
export function DipLeHieuUng({ html }: { html: string }) {
  // Nội dung do chính máy chủ POS dựng (hằng + số, không có dữ liệu người dùng) — xem hieu-ung-dip-le.php.
  return <div className="tgs-dl-dong" aria-hidden="true" dangerouslySetInnerHTML={{ __html: html }} />
}
