// [2026-12-23] RULE-4-F1 / NT-BH-029: nút "+ Tạo khách" ở màn bán — luồng kiểm khách mới qua GET /pos/customers/check (máy thật: action
// pos.customer.check của module pos kế toán). Bản hybrid không còn MSW nên kết quả hiện cho thu ngân phải đúng như cũ ở 4 tình huống:
// SĐT mới (dùng khách mới), SĐT đã có (mở khách cũ + câu báo), lỗi máy chủ, không có quyền (403).
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { HttpResponse, http } from 'msw'
import { create } from 'zustand'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { apiUrl } from '@/api/client'
import { exchangeTicket } from '@/api/auth'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { messageFor } from '@/core/messages/vi'

type Picked = { id?: string; name: string; phone: string } | undefined
const cart = create<{ customer: Picked; setCustomer: (c: Picked) => void }>((set) => ({
  customer: undefined,
  setCustomer: (customer) => set({ customer }),
}))
vi.mock('@/features/cart/store', () => ({
  useActiveTab: () => ({ id: 't1', lines: [], customer: cart.getState().customer }),
  useCart: <T,>(sel: (s: { setCustomer: (c: Picked) => void }) => T) => sel({ setCustomer: cart.getState().setCustomer }),
}))
vi.mock('@/application/useBootstrap', () => ({ useFeatures: () => ({ customerEdit: false }) }))

const { LegacyCustomerSearch } = await import('./LegacyCustomerSearch')

const checks: URL[] = []
const onRequest = ({ request }: { request: Request }) => {
  const u = new URL(request.url)
  if (u.pathname.endsWith('/pos/customers/check')) checks.push(u)
}

beforeAll(() => {
  server.listen({ onUnhandledRequest: 'error' })
  server.events.on('request:start', onRequest)
})
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  checks.length = 0
  cart.setState({ customer: undefined })
  await exchangeTicket('test-ticket')
})
afterEach(() => server.resetHandlers())

function show() {
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <LegacyCustomerSearch />
      </MemoryRouter>
    </QueryClientProvider>,
  )
}

/** Gõ SĐT chưa có trong danh sách → "+ Tạo khách" → tên → "Dùng khách mới". */
async function createWith(phone: string, name: string) {
  show()
  fireEvent.change(screen.getByRole('combobox', { name: 'Tìm khách' }), { target: { value: phone } })
  fireEvent.click(await screen.findByRole('button', { name: '+ Tạo khách' }))
  fireEvent.change(screen.getByPlaceholderText('Tên khách'), { target: { value: name } })
  fireEvent.click(screen.getByRole('button', { name: 'Dùng khách mới' }))
}

describe('màn bán — "+ Tạo khách" kiểm khách mới (GET /pos/customers/check)', () => {
  it('SĐT mới: chọn khách mới (tên + SĐT, chưa có mã) vào hoá đơn, gửi đúng SĐT và tên', async () => {
    await createWith('0911 222 333', 'Khách Thử')
    await waitFor(() => expect(cart.getState().customer).toEqual({ name: 'Khách Thử', phone: '0911222333' }))
    expect(checks).toHaveLength(1)
    expect(checks[0]!.searchParams.get('phone')).toBe('0911222333')
    expect(checks[0]!.searchParams.get('name')).toBe('Khách Thử')
    expect(screen.queryByRole('status')).toBeNull()
  })

  it('SĐT đã có (danh sách tìm chưa thấy, máy chủ thấy): mở khách cũ và báo câu của máy chủ', async () => {
    const old = db.customers[0]!
    // Ô tìm chưa thấy (vd. danh mục vừa thêm ở máy khác) → hiện "+ Tạo khách"; máy chủ kiểm lại theo SĐT thì thấy khách cũ.
    server.use(http.get(apiUrl('/pos/customers'), () => HttpResponse.json({ ok: true, data: [] })))
    await createWith(old.phone, 'Tên gõ khác')
    await waitFor(() => expect(cart.getState().customer).toMatchObject({ id: old.id, name: old.name, phone: old.phone }))
    expect(await screen.findByRole('status')).toHaveTextContent(`SĐT ${old.phone} đã thuộc khách ${old.name} (${old.id}) — không tạo mới, mở khách này`)
  })

  it('lỗi máy chủ: không chọn khách, hiện câu lỗi, cho bấm lại', async () => {
    server.use(http.get(apiUrl('/pos/customers/check'), () =>
      HttpResponse.json({ ok: false, error: { code: 'SOURCE_A_UNAVAILABLE', message: 'API kế toán không phản hồi' } }, { status: 503 })))
    await createWith('0911222444', 'Khách Lỗi')
    // Câu hiện = câu ApiError (mã có câu cố định thì dùng câu cố định) — giống hệt lúc còn MSW.
    expect(await screen.findByRole('status')).toHaveTextContent(messageFor('SOURCE_A_UNAVAILABLE', 'API kế toán không phản hồi'))
    expect(cart.getState().customer).toBeUndefined()
    expect(screen.getByRole('button', { name: 'Dùng khách mới' })).toBeEnabled()
  })

  it('403 (vé không có quyền bán ở cửa hàng): không chọn khách, hiện câu của máy chủ', async () => {
    server.use(http.get(apiUrl('/pos/customers/check'), () =>
      HttpResponse.json({ ok: false, error: { code: 'FORBIDDEN', message: 'Không có quyền pos:sell' } }, { status: 403 })))
    await createWith('0911222555', 'Khách Cấm')
    expect(await screen.findByRole('status')).toHaveTextContent(messageFor('FORBIDDEN', 'Không có quyền pos:sell'))
    expect(cart.getState().customer).toBeUndefined()
  })

  it('SĐT sai dạng / thiếu tên ở máy chủ (422): hiện câu kiểm của máy chủ, không chọn khách', async () => {
    server.use(http.get(apiUrl('/pos/customers/check'), () =>
      HttpResponse.json({ ok: false, error: { code: 'VALIDATION_ERROR', message: 'Thiếu tên khách', details: { reason: 'POS_MISSING_NAME' } } }, { status: 422 })))
    await createWith('0911222666', 'X')
    expect(await screen.findByRole('status')).toHaveTextContent('Thiếu tên khách')
    expect(cart.getState().customer).toBeUndefined()
  })
})
