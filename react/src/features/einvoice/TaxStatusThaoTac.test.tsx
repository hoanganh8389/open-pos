// [2026-11-25 Võ Hoàng] Thao tác của màn "Kiểm tra gửi thuế" trên REST giả (wpEinvoiceThaoTac.ts) — không gọi Viettel thật (đóng góp)
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { FAKE_CONFIRM_PASSWORD, resetEinvoiceThaoTacMock, setFakeBookClose, thaoTacCalls } from '@/mocks/handlers/group-b/wpEinvoiceThaoTac'
import { resetWpPaymentsMock } from '@/mocks/handlers/group-b/wpPayments'
import { server } from '@/mocks/node'
import TaxStatusPage from './TaxStatusPage'

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetWpPaymentsMock()
  resetEinvoiceThaoTacMock()
})
afterEach(() => server.resetHandlers())

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <TaxStatusPage />
    </QueryClientProvider>,
  )

/** Hộp đang mở trên cùng (hộp con nằm trên hộp chi tiết). */
const top = () => screen.getAllByRole('dialog').at(-1)!

async function openRow(code: string) {
  fireEvent.click(await screen.findByText(code))
  return screen.findByRole('dialog')
}

describe('thao tác màn kiểm tra gửi thuế', () => {
  it('dải khoá sổ', async () => {
    setFakeBookClose('23:59:59 31/10/2026')
    page()
    expect(await screen.findByText(/Shop đã KHÓA SỔ đến 23:59:59 31\/10\/2026/)).toBeTruthy()
  })

  it('chi tiết chứng từ tải bill phiếu bán như trang cũ', async () => {
    page()
    const d = await openRow('26002BT10102')
    expect(await within(d).findByText(/Đơn này có phiếu khuyến mãi tách riêng: 26002BT10102Z/)).toBeTruthy()
    expect(within(d).getByText('Sữa tươi ít đường 180ml')).toBeTruthy()
    expect(within(d).getByRole('button', { name: /Nhập HĐ thay thế/ })).toBeTruthy()
    expect(within(d).queryByRole('button', { name: /^Gửi lại$/ })).toBeNull()
  })

  it('gửi lại: hai bill, hàng dưới 24 tháng hỏi lần hai, lưu cờ dòng rồi gửi kèm dòng bị loại', async () => {
    page()
    const d = await openRow('26002BT10103')
    fireEvent.click(within(d).getByRole('button', { name: /^Gửi lại$/ }))
    expect(await within(top()).findByText('Bill khuyến mãi (mã Z) — KHÔNG gửi thuế')).toBeTruthy()
    expect(within(top()).getByText('26002BT10103Z')).toBeTruthy()
    expect(within(top()).getByText(/sản phẩm chính dưới 24 tháng tuổi/)).toBeTruthy()
    fireEvent.click(within(top()).getByRole('button', { name: /^Gửi lại$/ }))
    expect(await within(top()).findByText(/Đơn có sữa dưới 24 tháng \(SUA-U24\)/)).toBeTruthy()
    expect(thaoTacCalls.resend).toHaveLength(0)
    fireEvent.click(within(top()).getByRole('button', { name: /Xác nhận gửi lại/ }))
    await waitFor(() => expect(thaoTacCalls.resend).toHaveLength(1))
    expect(thaoTacCalls.dangerFlags[0]).toEqual({ id: 9103, flags: [{ item_id: 91032, danger_flag: 1 }, { item_id: 91031, danger_flag: 0 }] })
    // Quà cấp đơn của đơn có sữa dưới 24 tháng: luôn loại (như trang cũ).
    expect(thaoTacCalls.resend[0]).toEqual({ id: 9103, customer: { customer_name: 'Nguyễn Thị Lan', customer_phone: '0901234567' }, excludedItemIds: [91032] })
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })

  it('gửi lại: có mã số thuế thì bắt Tên + Địa chỉ trước khi gửi; lỗi Viettel báo ngay trong hộp', async () => {
    page()
    const d = await openRow('26002BT10105')
    fireEvent.click(within(d).getByRole('button', { name: /^Gửi lại$/ }))
    await within(top()).findByText('Bill gửi cơ quan thuế')
    fireEvent.change(within(top()).getByLabelText('Mã số thuế'), { target: { value: '0101234567' } })
    fireEvent.change(within(top()).getByLabelText('Tên khách hàng'), { target: { value: 'Trần Văn Minh' } })
    fireEvent.click(within(top()).getByRole('button', { name: /^Gửi lại$/ }))
    expect(await within(top()).findByText('Đã nhập mã số thuế — phải nhập Địa chỉ để ghi lên hoá đơn.')).toBeTruthy()
    expect(thaoTacCalls.resend).toHaveLength(0)
    fireEvent.change(within(top()).getByLabelText('Địa chỉ'), { target: { value: '12 Lê Lợi' } })
    fireEvent.click(within(top()).getByRole('button', { name: /^Gửi lại$/ }))
    expect((await within(top()).findAllByText('Không kết nối được Viettel (cURL error 28).')).length).toBeGreaterThan(0)
    expect(thaoTacCalls.resend[0]?.customer).toMatchObject({ customer_tax_code: '0101234567', customer_name: 'Trần Văn Minh', customer_address: '12 Lê Lợi' })
  })

  it('tra số Viettel: tự tra hụt → nhập tay số hoá đơn', async () => {
    page()
    const d = await openRow('26002BT10105')
    fireEvent.click(within(d).getByRole('button', { name: /Tra số Viettel/ }))
    fireEvent.click(within(top()).getByRole('button', { name: /^Tra số$/ }))
    expect(await within(top()).findByText(/Không tự tra được số/)).toBeTruthy()
    fireEvent.click(within(top()).getByRole('button', { name: /Lưu số hóa đơn/ }))
    expect(await within(top()).findByText('Chưa nhập số hóa đơn.')).toBeTruthy()
    fireEvent.change(within(top()).getByLabelText('Số hóa đơn Viettel'), { target: { value: 'C26MLY53566' } })
    fireEvent.click(within(top()).getByRole('button', { name: /Lưu số hóa đơn/ }))
    await waitFor(() => expect(thaoTacCalls.recover).toEqual([{ id: 9105 }, { id: 9105, manualInvoiceNo: 'C26MLY53566' }]))
  })

  it('hộp thao tác thuế: Enter + bấm nút cùng lượt chỉ gửi một yêu cầu tra số', async () => {
    page()
    const d = await openRow('26002BT10103')
    fireEvent.click(within(d).getByRole('button', { name: /Tra Viettel đền bù/ }))
    fireEvent.change(within(top()).getByLabelText('Số hóa đơn Viettel'), { target: { value: 'C26MPT12345' } })
    const send = within(top()).getByRole('button', { name: /Tra & gắn số/ })
    act(() => {
      fireEvent.submit(send.closest('form')!)
      fireEvent.click(send)
    })
    await waitFor(() => expect(thaoTacCalls.recover).toHaveLength(1))
    await new Promise((r) => setTimeout(r, 50))
    expect(thaoTacCalls.recover).toHaveLength(1)
  })

  it('gửi email hoá đơn: bấm hai lần liền chỉ gửi một yêu cầu', async () => {
    let posts = 0
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && new URL(request.url).pathname.endsWith('/email-portal')) posts++
    })
    page()
    const d = await openRow('26002BT10101')
    fireEvent.click(within(d).getByRole('button', { name: /Gửi email/ }))
    const box = top()
    fireEvent.change(within(box).getAllByRole('textbox')[0]!, { target: { value: 'lan@example.com' } })
    const send = within(box).getByRole('button', { name: /Gửi email/ })
    act(() => {
      fireEvent.click(send)
      fireEvent.click(send)
    })
    await waitFor(() => expect(posts).toBe(1))
    await new Promise((r) => setTimeout(r, 50))
    expect(posts).toBe(1)
    server.events.removeAllListeners()
  })

  it('tra Viettel đền bù: bắt nhập số, gửi kèm compensate', async () => {
    page()
    const d = await openRow('26002BT10103')
    fireEvent.click(within(d).getByRole('button', { name: /Tra Viettel đền bù/ }))
    fireEvent.click(within(top()).getByRole('button', { name: /Tra & gắn số/ }))
    expect(await within(top()).findByText('Chưa nhập số hóa đơn.')).toBeTruthy()
    fireEvent.change(within(top()).getByLabelText('Số hóa đơn Viettel'), { target: { value: 'sai-so' } })
    fireEvent.click(within(top()).getByRole('button', { name: /Tra & gắn số/ }))
    expect(await within(top()).findByText(/Không tra thấy hóa đơn số sai-so/)).toBeTruthy()
    fireEvent.change(within(top()).getByLabelText('Số hóa đơn Viettel'), { target: { value: 'C26MPT12345' } })
    fireEvent.click(within(top()).getByRole('button', { name: /Tra & gắn số/ }))
    await waitFor(() => expect(thaoTacCalls.recover.at(-1)).toEqual({ id: 9103, manualInvoiceNo: 'C26MPT12345', compensate: true }))
  })

  it('nhập HĐ thay thế: thiếu số / mật khẩu sai bị chặn, đúng thì gắn', async () => {
    page()
    const d = await openRow('26002BT10101')
    fireEvent.click(await within(d).findByRole('button', { name: /Nhập HĐ thay thế/ }))
    fireEvent.click(within(top()).getByRole('button', { name: /Gắn hóa đơn thay thế/ }))
    expect(await within(top()).findByText('Chưa nhập số hóa đơn thay thế.')).toBeTruthy()
    fireEvent.change(within(top()).getByLabelText('Số hóa đơn thay thế'), { target: { value: 'C26MPT00999' } })
    fireEvent.change(within(top()).getByLabelText('Mật khẩu xác nhận'), { target: { value: 'sai' } })
    fireEvent.click(within(top()).getByRole('button', { name: /Gắn hóa đơn thay thế/ }))
    expect(await within(top()).findByText('Mật khẩu không đúng.')).toBeTruthy()
    expect(thaoTacCalls.replacement).toHaveLength(0)
    fireEvent.change(within(top()).getByLabelText('Mật khẩu xác nhận'), { target: { value: FAKE_CONFIRM_PASSWORD } })
    fireEvent.click(within(top()).getByRole('button', { name: /Gắn hóa đơn thay thế/ }))
    await waitFor(() => expect(thaoTacCalls.replacement).toEqual([{ id: 9101, replacementInvoiceNo: 'C26MPT00999' }]))
  })

  it('cập nhật ngày HĐ: ngày + mật khẩu', async () => {
    page()
    const d = await openRow('26002BT10101')
    fireEvent.click(await within(d).findByRole('button', { name: /Cập nhật ngày HĐ/ }))
    fireEvent.click(within(top()).getByRole('button', { name: /Cập nhật ngày/ }))
    expect(await within(top()).findByText('Chưa nhập ngày hóa đơn.')).toBeTruthy()
    fireEvent.change(within(top()).getByLabelText('Ngày hóa đơn mới'), { target: { value: '26/11/2026' } })
    fireEvent.change(within(top()).getByLabelText('Mật khẩu xác nhận'), { target: { value: FAKE_CONFIRM_PASSWORD } })
    fireEvent.click(within(top()).getByRole('button', { name: /Cập nhật ngày/ }))
    await waitFor(() => expect(thaoTacCalls.invoiceDate).toEqual([{ id: 9101, invoiceDate: '2026-11-26' }]))
  })

  it('nhật ký CQT', async () => {
    page()
    const d = await openRow('26002BT10105')
    fireEvent.click(within(d).getByRole('button', { name: /Nhật ký CQT/ }))
    expect(await within(top()).findByText('cURL error 28: Operation timed out')).toBeTruthy()
    expect(within(top()).getByText('tx-gia-0001')).toBeTruthy()
  })

  it('điều chỉnh hoàn hàng: xem trước rồi mới phát hành', async () => {
    page()
    const d = await openRow('PHH-85075817')
    expect(await within(d).findByText('Khách đổi ý')).toBeTruthy()
    fireEvent.click(within(d).getByRole('button', { name: /Kiểm tra hóa đơn gốc/ }))
    expect(await within(top()).findByText('Hóa đơn gốc bị điều chỉnh')).toBeTruthy()
    expect(within(top()).getByText('Điều chỉnh giảm số lượng của hàng hóa dịch vụ: Sữa tươi ít đường 180ml')).toBeTruthy()
    expect(thaoTacCalls.confirm).toHaveLength(0)
    fireEvent.click(within(top()).getByRole('button', { name: /Gửi hóa đơn điều chỉnh/ }))
    expect(await within(top()).findByText('Đã gửi hóa đơn điều chỉnh giảm lên CQT thành công.')).toBeTruthy()
    expect(thaoTacCalls.confirm).toEqual([77])
    expect(within(top()).queryByRole('button', { name: /Gửi hóa đơn điều chỉnh/ })).toBeNull()
    fireEvent.click(within(top()).getByRole('button', { name: 'Xong' }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })
})
