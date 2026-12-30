// [2026-12-31 Võ Hoàng] Màn "Hộp thư và đối soát" (shop chế độ local): chữ trạng thái / mã đối soát + thao tác gửi ngay, gửi lại, chạy
// đối soát, đánh dấu đã xem — chạy trên REST giả (mocks/handlers/group-b/wpLocalSync.ts) (đóng góp)
import type { ReactNode } from 'react'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { http, HttpResponse } from 'msw'
import { MemoryRouter } from 'react-router-dom'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import type { ReconcileReport } from '@/api/localSync'
import { wpRestUrl } from '@/api/wpRest'
import { resetLocalSyncMock } from '@/mocks/handlers/group-b/wpLocalSync'
import { server } from '@/mocks/node'
import LocalSyncPage from './LocalSyncPage'
import { CODE_INFO, codeInfo, issueGroups, issueSummary, outboxCounts, outboxReason, outboxView, shortDate } from './localSyncRows'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetLocalSyncMock())
afterEach(() => {
  server.resetHandlers()
  vi.clearAllMocks()
})

const mount = (el: ReactNode = <LocalSyncPage />) =>
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>{el}</MemoryRouter>
    </QueryClientProvider>,
  )

describe('chữ và phép tính', () => {
  it('waiting = dòng pending đang chờ kế toán (waits > 0 hoặc lỗi chờ), không phải trạng thái máy chủ', () => {
    expect(outboxView({ status: 'pending', waits: 0, lastError: null })).toBe('pending')
    expect(outboxView({ status: 'pending', waits: 2, lastError: null })).toBe('waiting')
    expect(outboxView({ status: 'pending', waits: 0, lastError: 'PERIOD_LOCKED: kỳ 12/2026' })).toBe('waiting')
    expect(outboxView({ status: 'pending', waits: 0, lastError: 'NO_TRANSPORT: chưa có đường gửi kế toán (cầu nối G6b)' })).toBe('waiting')
    expect(outboxView({ status: 'dead', waits: 3, lastError: 'x' })).toBe('dead')
  })

  it('lý do bỏ tiền tố máy, giữ câu kế toán', () => {
    expect(outboxReason({ lastError: 'UNREACHABLE: HTTP 503' })).toBe('Không gọi được kế toán — HTTP 503')
    expect(outboxReason({ lastError: 'PERIOD_LOCKED: kỳ 12/2026' })).toBe('Kỳ kế toán đã khoá — kỳ 12/2026')
    expect(outboxReason({ lastError: 'VALIDATION: thiếu đơn vị' })).toBe('VALIDATION: thiếu đơn vị')
    expect(outboxReason({ lastError: 'FORBIDDEN: kế toán từ chối vì thiếu quyền (HTTP 403)' })).toBe('Thiếu quyền — kế toán từ chối vì thiếu quyền (HTTP 403)')
    expect(outboxReason({ lastError: null })).toBe('')
  })

  it('đếm: waiting tách khỏi pending của máy chủ', () => {
    const items = [
      { id: 1, topic: 't', refId: 'a', refCode: null, status: 'pending' as const, attempts: 0, waits: 1, nextAt: null, lastError: null, createdAt: null, sentAt: null },
      { id: 2, topic: 't', refId: 'b', refCode: null, status: 'pending' as const, attempts: 0, waits: 0, nextAt: null, lastError: null, createdAt: null, sentAt: null },
    ]
    expect(outboxCounts({ pending: 2, sending: 0, sent: 5, dead: 1 }, items)).toEqual({ pending: 1, waiting: 1, sending: 0, sent: 5, dead: 1 })
  })

  it('mã đối soát: đủ mã của sổ tay, mã chỉ báo cáo khớp danh sách loại trừ của máy chủ', () => {
    for (const code of ['missing_ledger', 'orphan_ledger', 'duplicate_code', 'ketoan_code', 'missing_outbox', 'outbox_stale', 'outbox_dead',
      'outbox_period_locked', 'outbox_forbidden', 'unused_codes', 'code_no_order', 'code_mismatch', 'promo_limit_gap', 'promo_limit_over', 'promo_use_missing',
      'promo_quota_gap', 'promo_quota_over', 'promo_customer_over', 'promo_customer_unchecked', 'fallback_missing_outbox',
      'offline_flag_rejected', 'offline_flag_ignored', 'offline_review', 'qr_waiting', 'qr_manual', 'bh10_oversold']) {
      expect(CODE_INFO[code], code).toBeDefined()
    }
    expect(Object.entries(CODE_INFO).filter(([, i]) => i.level === 'info').map(([c]) => c).sort()).toEqual(['code_no_order', 'offline_flag_ignored', 'unused_codes'])
    expect(codeInfo('ma_moi')).toMatchObject({ label: 'ma_moi', level: 'warning' })
  })

  it('nhóm: lỗi → cảnh báo → chỉ báo cáo; số đếm lấy của máy chủ', () => {
    const r: ReconcileReport = {
      date: '2026-12-30', checkedAt: '', ok: false, counts: { qr_waiting: 1, outbox_dead: 3, code_no_order: 1 },
      issues: { qr_waiting: [{ code: 'A' }], code_no_order: [{ code: 'B' }], outbox_dead: [{ code: 'C' }], unused_codes: [] },
    }
    expect(issueGroups(r).map((g) => [g.code, g.count])).toEqual([['outbox_dead', 3], ['qr_waiting', 1], ['code_no_order', 1]])
    expect(issueGroups(null)).toEqual([])
  })

  it('dòng lệch: mã nhận diện + các trường còn lại có nhãn', () => {
    expect(issueSummary({ outboxId: 2, orderId: 'ord-2', code: 'CN01.BW00002', attempts: 8 })).toEqual({
      ref: 'CN01.BW00002', detail: 'Dòng hộp thư: 2 · Mã đơn: ord-2 · Lần thử: 8',
    })
    expect(shortDate('2026-12-30')).toBe('30/12/2026')
  })
})

describe('màn', () => {
  it('hiện hộp thư (Chờ kế toán / Hỏng / Đã gửi), đối soát có giải thích, phiếu BH10 quá tồn', async () => {
    mount()
    const outbox = await screen.findByRole('region', { name: 'Hộp thư đi' })
    await within(outbox).findByText('CN01.BW00003')
    expect(within(outbox).getByRole('status', { name: 'Số dòng hộp thư' })).toHaveTextContent('Chờ kế toán: 1')
    expect(within(outbox).getByRole('status', { name: 'Số dòng hộp thư' })).toHaveTextContent('Hỏng: 1')
    expect(within(outbox).getByText('Không gọi được kế toán — HTTP 503')).toBeInTheDocument()
    // Chỉ dòng hỏng có nút gửi lại.
    expect(within(outbox).getAllByRole('button', { name: /^Gửi lại đơn/ })).toHaveLength(1)

    const rec = screen.getByRole('region', { name: 'Đối soát đêm' })
    await within(rec).findByText('Có lỗi')
    const blocks = within(rec).getAllByRole('article').map((a) => a.getAttribute('data-code'))
    expect(blocks).toEqual(['outbox_dead', 'bh10_oversold', 'offline_flag_rejected', 'qr_waiting'])
    expect(within(rec).getByRole('article', { name: 'Phiếu BH10 bán quá tồn' })).toHaveTextContent(/bán nhiều hơn tồn website/)

    const rv = screen.getByRole('region', { name: 'Phiếu BH10 bán quá tồn' })
    const row = (await within(rv).findByText('BH10.0001')).closest('tr')!
    expect(row).toHaveTextContent('100021001')
    expect(row).toHaveTextContent('-7')
  })

  it('gửi lại dòng hỏng phải qua hộp xác nhận; xong thì dòng về chờ gửi', async () => {
    const replays: string[] = []
    server.events.on('request:start', ({ request }) => {
      if (request.method === 'POST' && request.url.includes('/replay')) replays.push(request.url)
    })
    mount()
    const outbox = await screen.findByRole('region', { name: 'Hộp thư đi' })
    fireEvent.click(await within(outbox).findByRole('button', { name: 'Gửi lại đơn CN01.BW00002' }))
    const dialog = await screen.findByRole('alertdialog')
    expect(replays).toHaveLength(0)
    fireEvent.click(within(dialog).getByRole('button', { name: 'Gửi lại' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đơn CN01.BW00002 đã về hàng chờ gửi.'))
    expect(replays[0]).toMatch(/\/local-outbox\/2\/replay$/)
    await waitFor(() => expect(within(outbox).queryAllByRole('button', { name: /^Gửi lại đơn/ })).toHaveLength(0))
    server.events.removeAllListeners()
  })

  it('Gửi ngay báo kết quả; Chạy đối soát gửi ngày đang chọn', async () => {
    let runBody: unknown = null
    server.use(http.post(wpRestUrl('/local-reconcile/run'), async ({ request }) => {
      runBody = await request.json()
      return HttpResponse.json({ ok: true, data: { date: '2026-12-29', checkedAt: '2026-12-30T00:00:00Z', ok: true, counts: {}, issues: {} } })
    }))
    mount()
    const outbox = await screen.findByRole('region', { name: 'Hộp thư đi' })
    fireEvent.click(within(outbox).getByRole('button', { name: /Gửi ngay/ }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith(expect.stringMatching(/^Đã chạy gửi: 0 gửi được, 1 chờ kế toán/)))

    const rec = screen.getByRole('region', { name: 'Đối soát đêm' })
    const input = within(rec).getByLabelText('Ngày đối soát')
    fireEvent.change(input, { target: { value: '29/12/2026' } })
    fireEvent.blur(input)
    fireEvent.click(within(rec).getByRole('button', { name: /Chạy đối soát/ }))
    await waitFor(() => expect(runBody).toEqual({ date: '2026-12-29' }))
    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Đối soát 29/12/2026: không có lỗi.'))
  })

  it('Đã xem: dòng rời danh sách chờ xem; xem lại ở bộ lọc Đã xem', async () => {
    mount()
    const rv = await screen.findByRole('region', { name: 'Phiếu BH10 bán quá tồn' })
    fireEvent.click(await within(rv).findByRole('button', { name: 'Đã xem 100021001 phiếu BH10.0001' }))
    await within(rv).findByText('Không còn dòng chờ xem.')
    fireEvent.change(within(rv).getByLabelText('Lọc dòng chờ xem'), { target: { value: 'seen' } })
    expect(await within(rv).findByText(/^Đã xem 30\/12\/2026/)).toBeInTheDocument()
  })

  it('cầu nối chưa ghi bảng chờ xem → câu riêng, không lỗi', async () => {
    server.use(http.get(wpRestUrl('/local-reconcile/reviews'), () => HttpResponse.json({ ok: true, data: { items: [], available: false } })))
    mount()
    const rv = await screen.findByRole('region', { name: 'Phiếu BH10 bán quá tồn' })
    expect(await within(rv).findByText(/Chưa có phiếu BH10 nào bán quá tồn/)).toBeInTheDocument()
  })

  it('chưa có lần đối soát → câu trống; gửi lại hỏng (404) → báo câu máy chủ', async () => {
    server.use(
      http.get(wpRestUrl('/local-reconcile'), () => HttpResponse.json({ ok: true, data: { last: null, history: [] } })),
      http.post(wpRestUrl('/local-outbox/:id/replay'), () =>
        HttpResponse.json({ code: 'POS_OUTBOX_NOT_FOUND', message: 'Không có dòng chờ / hỏng với mã này.', data: { status: 404 } }, { status: 404 })),
    )
    mount()
    expect(await screen.findByText('Chưa có lần đối soát nào.')).toBeInTheDocument()
    fireEvent.click(await screen.findByRole('button', { name: 'Gửi lại đơn CN01.BW00002' }))
    fireEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Gửi lại' }))
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Không có dòng chờ / hỏng với mã này.'))
  })
})
