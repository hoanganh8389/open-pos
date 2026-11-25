import { describe, expect, it } from 'vitest'
import { buildQrForm, formFromConfig, imageProblem, qrFormProblem, type QrFormValues } from './qrConfig'

// Màn "Cấu hình QR và bill bán hàng": kiểm form cùng luật TGS_POS_QR_Config::save_config (máy chủ kiểm lại).

const empty = { qr_image_url: '', bill_image_url: '' }
const filled: QrFormValues = {
  submitter_name: 'Lan', contact_phone: '0900000000', submitter_role: 'Thu ngân', bill_shop_name: '', bill_address: '', bill_phone: '',
  bank_pick: '', account_number: '', account_holder: '', shop_note: '',
}
const img = (name = 'qr.png', type = 'image/png', size = 1000) => new File([new Uint8Array(size)], name, { type })

describe('cấu hình QR', () => {
  it('thiếu ảnh / người điền → nói đúng thứ còn thiếu', () => {
    expect(qrFormProblem(empty, { ...filled, submitter_name: ' ' }, {}, true)).toBe('Còn thiếu: ảnh mã QR, ảnh phiếu bán hàng, họ tên người điền.')
  })

  it('ảnh đã gửi lần trước thì không phải chọn lại; còn phải tích cam kết', () => {
    const sent = { qr_image_url: 'https://x/qr.png', bill_image_url: 'https://x/bill.png' }
    expect(qrFormProblem(sent, filled, {}, false)).toBe('Vui lòng tích vào ô cam kết các thông tin trên là đúng.')
    expect(qrFormProblem(sent, filled, {}, true)).toBe('')
    expect(qrFormProblem(empty, filled, { qr_image: img(), bill_image: img('bill.jpg', 'image/jpeg') }, true)).toBe('')
  })

  it('chỉ nhận ảnh JPG / PNG / WEBP / GIF, tối đa 8MB', () => {
    expect(imageProblem('Ảnh mã QR', img('a.heic', 'image/heic'))).toContain('chỉ nhận ảnh JPG, PNG, WEBP hoặc GIF')
    expect(imageProblem('Ảnh mã QR', img('a.png', 'image/png', 8 * 1024 * 1024 + 1))).toContain('lớn hơn 8MB')
    expect(imageProblem('Ảnh mã QR', img())).toBe('')
    expect(imageProblem('Ảnh mã QR', null)).toBe('')
  })

  it('FormData cùng tên ô như modal cũ', () => {
    const f = img()
    const fd = buildQrForm({ ...filled, bank_pick: '970415' }, { qr_image: f }, true)
    expect(fd.get('submitter_name')).toBe('Lan')
    expect(fd.get('bank_pick')).toBe('970415')
    expect(fd.get('qr_image')).toBeInstanceOf(File)
    expect(fd.get('bill_image')).toBeNull()
    expect(fd.get('confirm')).toBe('1')
    expect(buildQrForm(filled, {}, false).get('confirm')).toBeNull()
  })

  it('form điền sẵn từ cấu hình đã lưu (ngân hàng theo BIN)', () => {
    const v = formFromConfig({ ...empty, submitter_name: 'Lan', submitter_role: 'Thu ngân', contact_phone: '09', bank_bin: '970436' })
    expect(v).toMatchObject({ submitter_name: 'Lan', bank_pick: '970436', shop_note: '' })
  })
})
