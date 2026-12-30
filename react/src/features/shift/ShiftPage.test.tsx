import 'fake-indexeddb/auto'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { formatVnd } from '@tgs/pos-core'
import { exchangeTicket } from '@/api/auth'
import type { Order, OrderDraft } from '@/api/types'
import { FallbackBanner } from '@/features/fallback/FallbackBanner'
import { currentFallbackScope, fallbackCloseNote, pendingFallback, useFallback, type QueuedOrder } from '@/application/fallbackStore'
import { addProduct, initialCart, toCartProduct } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import ShiftPage from './ShiftPage'
import { ShiftDialog } from './ShiftDialog'
import { useShiftDialog } from './shiftDialogStore'

// [2026-12-09 11:43 PM Võ Hoàng] NGHIEM-THU — NT-BH-112 (W-11): chốt ca khi máy còn đơn bán lúc mất mạng chưa gửi về kế toán. (đóng góp)

const queued = (id: string, total: number): QueuedOrder => ({
  key: `k-${id}`,
  draft: { id } as unknown as OrderDraft,
  order: { id, total } as unknown as Order,
  wpSaved: true,
  tries: 1,
  queuedAt: new Date().toISOString(),
})

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  useFallback.setState({ active: false, manual: false, failures: 0, queue: [], replaying: false, authExpired: false })
  useCart.setState({ ...initialCart(Date.now()), ready: true })
  await exchangeTicket('test-ticket')
  useFallback.setState({ scope: currentFallbackScope() })
})
afterEach(() => server.resetHandlers())

const page = () =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <ShiftPage />
      </MemoryRouter>
    </QueryClientProvider>,
  )

// [2026-12-23 10:58 PM Võ Hoàng] Chốt 23/12 mục 6: không còn ô gõ tổng — đếm két qua bảng mệnh giá (két trống ghi 0 ở Tiền lẻ khác).
async function fill(label: string, v: string) {
  const cell = await screen.findByLabelText(label)
  fireEvent.change(cell, { target: { value: v } })
  fireEvent.blur(cell)
}
const countCash = (n: number) => fill('Tiền lẻ khác', String(n))

describe('NT-BH-112 — chốt ca khi còn đơn mất mạng chưa gửi', () => {
  it('đếm số đơn + tổng tiền hàng đợi; lý do ghép vào ghi chú ca, tối đa 500 ký tự', () => {
    const p = pendingFallback([queued('a', 120000), queued('b', 35500)])
    expect(p).toEqual({ count: 2, total: 155500 })
    expect(pendingFallback([])).toEqual({ count: 0, total: 0 })
    expect(fallbackCloseNote(p, '  hết giờ, mai gửi  ', formatVnd)).toBe(`Còn 2 đơn mất mạng chưa gửi kế toán (${formatVnd(155500)}): hết giờ, mai gửi`)
    expect(fallbackCloseNote(p, 'x'.repeat(600), formatVnd)).toHaveLength(500)
  })

  it('không còn đơn dự phòng: chốt ca như cũ, không bắt lý do', async () => {
    page()
    await countCash(0)
    expect(screen.queryByTestId('shift-fallback-pending')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /^\s*Chốt ca$/ }))
    expect(await screen.findByText(/Đã chốt ca lúc/)).toBeTruthy()
    expect(db.closedShifts).toHaveLength(1)
  })

  it('còn 2 đơn: hiện số đơn + tổng tiền, chặn chốt khi chưa ghi lý do; ghi lý do thì chốt, ghi chú ca mang số đơn', async () => {
    useFallback.setState({ queue: [queued('a', 120000), queued('b', 35500)] })
    page()
    const box = await screen.findByTestId('shift-fallback-pending')
    expect(box.textContent).toContain('Còn 2 đơn bán lúc mất mạng chưa gửi về kế toán')
    expect(box.textContent).toContain(formatVnd(155500))
    expect(screen.getByRole('button', { name: 'Gửi bù ngay' })).toBeTruthy()
    await countCash(0)
    fireEvent.click(screen.getByRole('button', { name: /Vẫn chốt ca/ }))
    await new Promise((r) => setTimeout(r, 50))
    expect(db.closedShifts).toHaveLength(0)
    expect(screen.getByText('Lý do vẫn chốt (bắt buộc)')).toBeTruthy()

    fireEvent.change(screen.getByLabelText('Ghi chú chốt ca'), { target: { value: 'mất mạng tới cuối ngày' } })
    fireEvent.click(screen.getByRole('button', { name: /Vẫn chốt ca/ }))
    await waitFor(() => expect(db.closedShifts).toHaveLength(1))
    expect(db.closedShifts[0]!.note).toBe(`Còn 2 đơn mất mạng chưa gửi kế toán (${formatVnd(155500)}): mất mạng tới cuối ngày`)
    expect(await screen.findByText(/Ghi chú: Còn 2 đơn mất mạng/)).toBeTruthy()
  })

  it('dải dự phòng nhắc không xoá dữ liệu trình duyệt / không đổi máy khi còn đơn', () => {
    useFallback.setState({ queue: [queued('a', 1000)] })
    render(
      <QueryClientProvider client={new QueryClient()}>
        <FallbackBanner />
      </QueryClientProvider>,
    )
    expect(screen.getByTestId('fallback-banner').textContent).toContain('Không xoá dữ liệu trình duyệt, không đổi máy cho tới khi gửi xong.')
  })
})

// [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: đếm két theo mệnh giá (bắt buộc) + việc chuyển ca sau (không chặn) (đóng góp)
describe('chốt 23/12 mục 6 — đếm két theo mệnh giá', () => {
  it('chưa đếm thì không chốt; 2×500.000 + 3×10.000 + lẻ 5.000 → đếm được 1.035.000, gửi cashCount (chỉ dòng có tờ) + cashOther', async () => {
    page()
    fireEvent.click(await screen.findByRole('button', { name: /^\s*Chốt ca$/ }))
    await new Promise((r) => setTimeout(r, 50))
    expect(db.closedShifts).toHaveLength(0)
    expect(screen.getByText('Chưa đếm két')).toBeTruthy()

    await fill('Số tờ 500.000', '2')
    await fill('Số tờ 10.000', '3')
    await fill('Tiền lẻ khác', '5000')
    expect(screen.getByTestId('shift-counted').textContent).toBe(formatVnd(1_035_000))
    expect(screen.getByText(`Thừa ${formatVnd(1_035_000)}`)).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: /^\s*Chốt ca$/ }))
    await waitFor(() => expect(db.closedShifts).toHaveLength(1))
    expect(db.closedShifts[0]).toMatchObject({
      countedCash: 1_035_000,
      cashCount: [{ denom: 500_000, qty: 2 }, { denom: 10_000, qty: 3 }],
      cashOther: 5_000,
    })
  })

  it('cảnh báo máy chủ + hoá đơn đang giữ trên máy: hiện vàng, không chặn, không bắt lý do', async () => {
    db.shiftWarnings = [
      { kind: 'transfer_receive_pending', count: 2, message: 'Còn 2 phiếu chuyển kho chờ nhận' },
      { kind: 'online_open', count: 1, message: 'Còn 1 đơn online chưa xử lý' },
    ]
    const p = db.products[0]!
    useCart.setState({ ...addProduct(initialCart(Date.now()), toCartProduct(p), Date.now()), ready: true })
    page()
    const box = await screen.findByTestId('shift-warnings')
    const items = within(box).getAllByRole('listitem').map((li) => li.textContent)
    expect(items).toEqual(['Còn 2 phiếu chuyển kho chờ nhận', 'Còn 1 đơn online chưa xử lý', 'Còn 1 hoá đơn đang giữ trên máy này (chưa thanh toán)'])
    await countCash(0)
    fireEvent.click(screen.getByRole('button', { name: /^\s*Chốt ca$/ }))
    await waitFor(() => expect(db.closedShifts).toHaveLength(1))
    expect(db.closedShifts[0]!.forced).toBe(false)
  })
})

describe('chốt 23/12 mục 6 — hộp thoại ca trên màn bán', () => {
  it('vào POS chưa có ca → tự bật hộp "Mở ca"; mở ca xong hộp đóng; không tự bật lại', async () => {
    db.shift = null
    useShiftDialog.setState({ open: false, prompted: false })
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <MemoryRouter>
          <ShiftDialog />
        </MemoryRouter>
      </QueryClientProvider>,
    )
    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).getByRole('heading', { name: 'Mở ca' })).toBeTruthy()
    await fill('Tiền đầu ca', '500000')
    fireEvent.click(within(dialog).getByRole('button', { name: 'Mở ca' }))
    await waitFor(() => expect(useShiftDialog.getState().open).toBe(false))
    expect(db.shift).toMatchObject({ openingCash: 500_000 })
    expect(useShiftDialog.getState().prompted).toBe(true)
  })
})
