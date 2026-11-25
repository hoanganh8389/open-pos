import { fireEvent, render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { backofficeWp } from '@/api/backofficeWp'
import { resetWpBackofficeMock } from '@/mocks/handlers/group-b/wpBackoffice'
import { server } from '@/mocks/node'
import QrConfigPage from './QrConfigPage'

// Màn "Cấu hình QR và bill bán hàng" trên REST giả tgs-pos/v1/qr-config. Gửi multipart: jsdom không đưa được FormData có tệp qua
// fetch của Node nên ở đây bắt lời gọi lưu (kiểm các ô gửi đi); đường multipart thật kiểm ở src/api/backofficeWp.test.ts (môi trường node).

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetWpBackofficeMock())
afterEach(() => {
  server.resetHandlers()
  vi.restoreAllMocks()
})

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <QrConfigPage />
    </QueryClientProvider>,
  )
const img = (name: string) => new File([new Uint8Array(10)], name, { type: 'image/png' })

describe('màn cấu hình QR', () => {
  it('shop mới: báo thiếu, kiểm trước khi gửi, gửi đủ thì chuyển sang "đã gửi"', async () => {
    page()
    expect(await screen.findByText('Cửa hàng còn thiếu:')).toBeTruthy()
    expect(screen.getByText('Ảnh mã QR')).toBeTruthy()

    fireEvent.click(screen.getByRole('button', { name: /Gửi thông tin/ }))
    expect((await screen.findByRole('alert')).textContent).toBe('Còn thiếu: ảnh mã QR, ảnh phiếu bán hàng, họ tên người điền, số điện thoại, chức vụ tại cửa hàng.')

    const [qr, bill] = document.querySelectorAll<HTMLInputElement>('input[type=file]')
    fireEvent.change(qr!, { target: { files: [img('qr.png')] } })
    fireEvent.change(bill!, { target: { files: [img('bill.png')] } })
    fireEvent.change(screen.getByLabelText(/Họ và tên/), { target: { value: 'Nguyễn Lan' } })
    fireEvent.change(screen.getByLabelText(/Số điện thoại \/ Zalo/), { target: { value: '0900000000' } })
    fireEvent.change(screen.getByLabelText(/Chức vụ tại cửa hàng/), { target: { value: 'Thu ngân' } })
    fireEvent.change(screen.getByLabelText('Ngân hàng'), { target: { value: '970415' } })
    fireEvent.click(screen.getByRole('button', { name: /Gửi thông tin/ }))
    expect((await screen.findByRole('alert')).textContent).toBe('Vui lòng tích vào ô cam kết các thông tin trên là đúng.')

    const config = { qr_image_url: 'https://x/qr.png', bill_image_url: 'https://x/bill.png', bill_shop_name: '', bill_address: '', bill_phone: '', bank_bin: '970415', bank_code: 'ICB', bank_name: 'VietinBank', account_number: '', account_holder: '', submitter_name: 'Nguyễn Lan', submitter_role: 'Thu ngân', contact_phone: '0900000000', shop_note: '', submitted_by_name: 'NV', submitted_at: '2026-11-25 09:00:00', submit_count: 1 }
    const save = vi.spyOn(backofficeWp, 'saveQrConfig').mockResolvedValue({ message: 'Đã gửi đủ thông tin. Cảm ơn cửa hàng!', config, missing: {}, configured: true, canEdit: true, banks: [{ bin: '970415', code: 'ICB', name: 'VietinBank' }], shopName: 'Shop' })
    fireEvent.click(screen.getByRole('checkbox', { name: 'Cam kết thông tin đúng' }))
    fireEvent.click(screen.getByRole('button', { name: /Gửi thông tin/ }))
    expect(await screen.findByText(/Đã gửi đủ thông tin — Nguyễn Lan/)).toBeTruthy()
    const fd = save.mock.calls[0]![0]
    expect(fd.get('submitter_name')).toBe('Nguyễn Lan')
    expect(fd.get('bank_pick')).toBe('970415')
    expect(fd.get('confirm')).toBe('1')
    expect((fd.get('qr_image') as File).name).toBe('qr.png')
    expect(screen.getByRole('button', { name: /Gửi lại/ })).toBeTruthy()
    expect((screen.getByLabelText('Ngân hàng') as HTMLSelectElement).value).toBe('970415')
  })
})
