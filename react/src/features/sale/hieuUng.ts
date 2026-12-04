// [2026-12-04 Võ Hoàng] Hiệu ứng động của giao diện theo dịp (Noel, Tết, Ngày Văn hoá Việt Nam) — bật / tắt ngay ở màn bán (đóng góp)
//
// Máy chủ (templates/front/partials/shop-theme/hieu-ung-dip-le.php) in <template id="pos-dip-le-hieu-ung"> khi giao diện đang
// chọn có hiệu ứng. Không có template → giao diện không có hiệu ứng: không hiện nút, không chèn gì.
// Bật: chép nội dung template vào khung .pos-compact-shell (lớp nền sau mọi panel, CSS ở assets/css/dip-le-hieu-ung.css) và
// gắn lớp has-hieu-ung. Tắt: gỡ hẳn lớp động — không còn animation nào chạy, nền về hoạ tiết tĩnh như trước.
// Nhớ theo máy (localStorage). Chưa chọn lần nào: bật, trừ máy đặt "giảm chuyển động" (prefers-reduced-motion) thì tắt.
import { create } from 'zustand'

export const HIEU_UNG_KEY = 'tgs_pos_hieu_ung_dong'
export const HIEU_UNG_TEMPLATE_ID = 'pos-dip-le-hieu-ung'

/** Trạng thái đầu: đã chọn trên máy thì theo đó; chưa chọn thì bật, trừ máy đặt giảm chuyển động. */
export function macDinhBat(daLuu: string | null, giamChuyenDong: boolean): boolean {
  if (daLuu === 'bat') return true
  if (daLuu === 'tat') return false
  return !giamChuyenDong
}

function docDaLuu(): string | null {
  try {
    return window.localStorage.getItem(HIEU_UNG_KEY)
  } catch {
    return null
  }
}

function giamChuyenDong(): boolean {
  try {
    return typeof window !== 'undefined' && typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches
  } catch {
    return false
  }
}

type HieuUngState = { bat: boolean; doi: () => void }

export const useHieuUng = create<HieuUngState>((set, get) => ({
  bat: typeof window === 'undefined' ? false : macDinhBat(docDaLuu(), giamChuyenDong()),
  doi: () => {
    const bat = !get().bat
    try {
      window.localStorage.setItem(HIEU_UNG_KEY, bat ? 'bat' : 'tat')
    } catch {
      // Máy chặn lưu: vẫn đổi trong phiên này
    }
    set({ bat })
  },
}))

/** Nội dung lớp động máy chủ in sẵn; giao diện không có hiệu ứng → null. */
export function mauHieuUng(): string | null {
  if (typeof document === 'undefined') return null
  const t = document.getElementById(HIEU_UNG_TEMPLATE_ID)
  return t instanceof HTMLTemplateElement && t.innerHTML.trim() !== '' ? t.innerHTML : null
}
