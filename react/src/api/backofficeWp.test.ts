// @vitest-environment node
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { resetWpBackofficeMock } from '@/mocks/handlers/group-b/wpBackoffice'
import { server } from '@/mocks/node'
import { backofficeWp } from './backofficeWp'
import { ApiError } from './client'
import { wpRestUrl } from './wpRest'

// [2026-11-25 Võ Hoàng] REST WP tgs-pos/v1 của ba màn thay trang cũ, trên bản giả (khuôn REST WP: lỗi { code, message, data }).

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpBackofficeMock())
afterEach(() => server.resetHandlers())

describe('REST WP màn sau bán', () => {
  it('đường dẫn dưới /wp-json/tgs-pos/v1', () => {
    expect(wpRestUrl('/qr-config')).toMatch(/\/wp-json\/tgs-pos\/v1\/qr-config$/)
  })

  it('giao dịch: phân trang máy chủ; lỗi REST → ApiError giữ mã + câu báo', async () => {
    const p = await backofficeWp.paymentTransactions({ from: '2026-11-25', to: '2026-11-25', page: 1, size: 50 })
    expect(p).toMatchObject({ total: 57, page: 1, size: 50 })
    expect(p.rows).toHaveLength(7)
    const e = await backofficeWp.paymentTransactions({ from: '2026-11-26', to: '2026-11-25', page: 0, size: 50 }).catch((x: unknown) => x)
    expect(e).toBeInstanceOf(ApiError)
    expect(e).toMatchObject({ status: 422, code: 'invalid_range', message: '"Từ ngày" phải nhỏ hơn hoặc bằng "Đến ngày".' })
  })

  it('gửi thuế: danh sách, PDF (chỉ hoá đơn đã xong), email đa địa chỉ', async () => {
    const l = await backofficeWp.einvoiceStatuses({ from: '2026-11-25', to: '2026-11-25' })
    expect(l.items.length).toBe(6)
    const pdf = await backofficeWp.einvoicePdf(9101)
    expect(atob(pdf.file_bytes_base64)).toContain('%PDF')
    await expect(backofficeWp.einvoicePdf(9103)).rejects.toMatchObject({ status: 400, message: 'Chỉ xem PDF cho hóa đơn đã gửi CQT thành công.' })
    await expect(backofficeWp.einvoicePdf(1)).rejects.toMatchObject({ status: 404 })
    await expect(backofficeWp.einvoiceEmailPortal(9101, [])).rejects.toMatchObject({ status: 422, details: { field: 'emails' } })
    expect(await backofficeWp.einvoiceEmailPortal(9101, ['a@b.vn'])).toMatchObject({ message: 'Đã gửi hóa đơn tới a@b.vn.' })
  })

  it('cấu hình QR: multipart — thiếu thì 422 nói đúng thứ thiếu; đủ + cam kết thì lưu, lần sau đọc lại được', async () => {
    expect((await backofficeWp.qrConfig()).configured).toBe(false)
    const fd = new FormData()
    fd.set('submitter_name', 'Lan')
    await expect(backofficeWp.saveQrConfig(fd)).rejects.toMatchObject({ status: 422, code: 'missing' })
    fd.set('contact_phone', '0900000000')
    fd.set('submitter_role', 'Thu ngân')
    fd.set('bank_pick', '970436')
    fd.set('qr_image', new File([new Uint8Array(4)], 'qr.png', { type: 'image/png' }))
    fd.set('bill_image', new File([new Uint8Array(4)], 'bill.png', { type: 'image/png' }))
    await expect(backofficeWp.saveQrConfig(fd)).rejects.toMatchObject({ code: 'not_confirmed' })
    fd.set('confirm', '1')
    const r = await backofficeWp.saveQrConfig(fd)
    expect(r).toMatchObject({ configured: true, config: { bank_name: 'Vietcombank', submitter_name: 'Lan' } })
    expect((await backofficeWp.qrConfig()).config.qr_image_url).toContain('qr.png')
  })
})
