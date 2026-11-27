// [2026-11-28 10:30 PM Võ Hoàng] Thử lại 28/11: số dư điểm hiện hai kiểu (khối Khách hàng 4.114,5 · hộp Khuyến mãi 4.115 — formatVnd làm
// tròn lên số điểm khách đang có). Một hàm chung: đúng số dư, giữ phần lẻ của điểm cũ (tích trước NT-BH-059), không làm tròn lên (đóng góp)
/** Điểm thành viên để hiện: tối đa 2 chữ số lẻ, kiểu vi-VN (4.114,5). */
export const formatPoints = (n: number): string => (Math.round(n * 100) / 100).toLocaleString('vi-VN', { maximumFractionDigits: 2 })
