import { create } from 'zustand'

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: mở ca / chốt ca thành hộp thoại trên màn bán (thay tab "Chốt ca").
// Nút dưới thẻ nhân viên, ô "Chưa mở ca" và lời nhắc lúc vào POS đều bật cùng một hộp. `prompted`: đã nhắc mở ca lần này
// (một lần mỗi lần tải trang / đăng nhập) — đóng hộp thì không bật lại. (đóng góp)

type ShiftDialogState = { open: boolean; prompted: boolean }

export const useShiftDialog = create<ShiftDialogState>(() => ({ open: false, prompted: false }))

export const openShiftDialog = () => useShiftDialog.setState({ open: true })
export const closeShiftDialog = () => useShiftDialog.setState({ open: false })

/** Bootstrap vừa tải: chi nhánh chưa có ca mở và chưa nhắc lần nào → bật hộp Mở ca (chỉ nhắc, đóng được). */
export function promptOpenShiftOnce(hasOpenShift: boolean) {
  if (useShiftDialog.getState().prompted) return
  useShiftDialog.setState(hasOpenShift ? { prompted: true } : { prompted: true, open: true })
}
