// [2026-12-26 Võ Hoàng] G9a — mất mạng ở máy (shop nguồn `local`): trạng thái bản khởi động lưu máy đang dùng (đóng góp)
import { create } from 'zustand'

/**
 * Shop nguồn `local` mất mạng tới website (kế hoạch KE-HOACH-DOC-LAP-KE-TOAN G9a, M3): màn bán chạy bằng bản khởi động (ca, cài đặt bán,
 * hình thức thu, quyền) + danh mục + khuyến mại đã lưu trên máy, tối đa LOCAL_OFFLINE_DAYS ngày kể từ lần đồng bộ cuối. Quá hạn → không bán,
 * báo rõ (không bán bằng giá / khuyến mại quá cũ). Có mạng lại là tự xoá cờ (useBootstrap tải được bản mới).
 * Đề xuất 7 ngày = đúng hạn dải số website cấp cho máy (200 số / 7 ngày) — chờ anh Hoàng xác nhận.
 */
export const LOCAL_OFFLINE_DAYS = 7

export const LOCAL_OFFLINE_EXPIRED = 'LOCAL_OFFLINE_EXPIRED'

type OfflineBoot = {
  /** Ngày (yyyy-mm-dd) của bản khởi động lưu máy đang dùng; null = bản vừa tải từ website. */
  day: string | null
  /** Ngày của bản lưu đã quá hạn (không dùng); null = không quá hạn. */
  expired: string | null
}

export const useOfflineBoot = create<OfflineBoot>(() => ({ day: null, expired: null }))

/** yyyy-mm-dd → dd/mm/yyyy. */
export function viDay(day: string): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(day)
  return m ? `${m[3]}/${m[2]}/${m[1]}` : day
}

export function offlineStaleNote(day: string): string {
  return `Mất kết nối website — đang bán bằng dữ liệu cũ từ ${viDay(day)} (giá, khuyến mại, ca lưu trên máy). Có mạng lại máy tự cập nhật và gửi bù đơn.`
}

export function offlineExpiredMessage(day: string): string {
  return `Dữ liệu bán trên máy đã cũ hơn ${LOCAL_OFFLINE_DAYS} ngày (lưu ngày ${viDay(day)}). Cần có mạng tới website để tải lại rồi mới bán tiếp.`
}
