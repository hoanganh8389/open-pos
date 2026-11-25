// [2026-11-25 Võ Hoàng] Màn "Cấu hình QR và bill bán hàng" — kiểm form theo đúng luật TGS_POS_QR_Config::save_config() (đóng góp)
import type { QrConfig } from '@/api/backofficeWp'

export type QrFormValues = {
  submitter_name: string
  contact_phone: string
  submitter_role: string
  bill_shop_name: string
  bill_address: string
  bill_phone: string
  /** BIN ngân hàng chọn từ danh sách ('' = không chọn). */
  bank_pick: string
  account_number: string
  account_holder: string
  shop_note: string
}

export type QrFiles = { qr_image?: File | null; bill_image?: File | null }

export const ROLE_SUGGESTIONS = ['Cửa hàng trưởng', 'Quản lý cửa hàng', 'Nhân viên bán hàng', 'Thu ngân', 'Chủ cửa hàng']

export function formFromConfig(c: QrConfig): QrFormValues {
  return {
    submitter_name: c.submitter_name ?? '',
    contact_phone: c.contact_phone ?? '',
    submitter_role: c.submitter_role ?? '',
    bill_shop_name: c.bill_shop_name ?? '',
    bill_address: c.bill_address ?? '',
    bill_phone: c.bill_phone ?? '',
    bank_pick: c.bank_bin ?? '',
    account_number: c.account_number ?? '',
    account_holder: c.account_holder ?? '',
    shop_note: c.shop_note ?? '',
  }
}

/**
 * Thứ bắt buộc còn thiếu trước khi gửi (máy chủ kiểm lại cùng luật): hai ảnh (đã gửi lần trước thì không phải chọn lại) + ba ô
 * người điền; rồi mới tới ô cam kết. Rỗng = gửi được.
 */
export function qrFormProblem(config: Pick<QrConfig, 'qr_image_url' | 'bill_image_url'>, v: QrFormValues, files: QrFiles, confirmed: boolean): string {
  const missing: string[] = []
  if (!config.qr_image_url && !files.qr_image) missing.push('ảnh mã QR')
  if (!config.bill_image_url && !files.bill_image) missing.push('ảnh phiếu bán hàng')
  if (!v.submitter_name.trim()) missing.push('họ tên người điền')
  if (!v.contact_phone.trim()) missing.push('số điện thoại')
  if (!v.submitter_role.trim()) missing.push('chức vụ tại cửa hàng')
  if (missing.length) return `Còn thiếu: ${missing.join(', ')}.`
  if (!confirmed) return 'Vui lòng tích vào ô cam kết các thông tin trên là đúng.'
  return ''
}

/** Ảnh chọn được: JPG / PNG / WEBP / GIF, tối đa 8MB (máy chủ kiểm lại theo nội dung tệp). */
export function imageProblem(label: string, f: File | null | undefined): string {
  if (!f) return ''
  if (!['image/jpeg', 'image/png', 'image/webp', 'image/gif'].includes(f.type)) {
    return `${label} ("${f.name}"): chỉ nhận ảnh JPG, PNG, WEBP hoặc GIF. Nếu chụp bằng iPhone, vào Cài đặt > Camera > Định dạng và chọn "Tương thích nhất", rồi chụp lại.`
  }
  if (f.size > 8 * 1024 * 1024) return `${label} ("${f.name}"): lớn hơn 8MB. Vui lòng chụp lại hoặc giảm dung lượng ảnh.`
  return ''
}

/** FormData cùng tên ô như modal cũ (POST tgs-pos/v1/qr-config). */
export function buildQrForm(v: QrFormValues, files: QrFiles, confirmed: boolean): FormData {
  const fd = new FormData()
  for (const [k, val] of Object.entries(v)) fd.set(k, val)
  if (files.qr_image) fd.set('qr_image', files.qr_image)
  if (files.bill_image) fd.set('bill_image', files.bill_image)
  if (confirmed) fd.set('confirm', '1')
  return fd
}
