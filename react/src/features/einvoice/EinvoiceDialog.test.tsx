import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest'
import { HttpResponse, http } from 'msw'
import { CORE_VERSION, cartTotals, formatVnd, uuidv7 } from '@tgs/pos-core'
import { exchangeTicket } from '@/api/auth'
import { api } from '@/api/client'
import { einvoice, einvoiceSaleUrl, lookupTaxCode, validTaxCode } from '@/api/einvoice'
import { submitOrder } from '@/api/orders'
import type { Bootstrap, Order, OrderDraft } from '@/api/types'
import { buildDraft, customerInvoiceInfo, localBusinessDate } from '@/features/checkout/checkout'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { afterPayEinvoiceOrder } from './autoOpen'
import { EinvoiceDialog } from './EinvoiceDialog'
import { deviceInvoices } from './deviceQueue'
import { sendTaxInBackground } from './sendInBackground'

// NT-BH-034: màn "Khách xuất hoá đơn" làm y POS cũ — tự mở sau thanh toán, điền sẵn khách, tra MST, luật bắt buộc, in bill
// trước + phát hành ngầm (email PDF, Zalo), không hoãn (chốt 01/12), dưới 24 tháng bấm 2 lần, Viettel từ chối MST → mở lại form.

let boot: Bootstrap
beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
  boot = await api.get<Bootstrap>('/pos/bootstrap')
})
afterEach(() => server.resetHandlers())

async function sell(customer: OrderDraft['customer'] = { retail: true }): Promise<Order> {
  const p = db.products.find((x) => x.sendTax && x.taxRate !== null && (db.stock.get(x.sku) ?? 0) >= 3)!
  const { total } = cartTotals([{ sku: p.sku, unitPrice: p.price, qty: 1, taxRate: p.taxRate }])
  return (await submitOrder({
    id: uuidv7(), reservedCode: boot.reservedCodes.sale[0], businessDate: localBusinessDate(), shiftId: boot.openShift!.id, exportReasonCode: 'XBA',
    customer, lines: [{ lineId: uuidv7(), productId: p.id, sku: p.sku, unitName: p.unitName, unitQty: 1, clientUnitPrice: p.price }],
    promotionSelections: [], payment: { mode: 'cash', cashGiven: total }, clientTotal: total, coreVersion: CORE_VERSION, promotionsVersion: boot.promotionsVersion,
  }, uuidv7())).order
}

function open(order: Order, props: { onPrint?: () => void; onClose?: () => void; onBuyerError?: (o: Order, m: string) => void } = {}) {
  return render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <EinvoiceDialog order={order} onClose={props.onClose ?? (() => {})} {...(props.onPrint ? { onPrint: props.onPrint } : {})} {...(props.onBuyerError ? { onBuyerError: props.onBuyerError } : {})} />
    </QueryClientProvider>,
  )
}
const input = (label: string) => screen.getByLabelText(label) as HTMLInputElement
const type = (label: string, value: string) => fireEvent.change(input(label), { target: { value } })
const ledgerOf = (o: Order) => db.einvoiceLedger.get(o.id)!
/** Đợi màn đọc xong đơn (form hiện) rồi trả nút gửi. */
async function ready(name: RegExp = /In bill \(Enter\)/) {
  await screen.findByLabelText('Mã số thuế / CCCD', {}, { timeout: 3000 })
  return screen.getByRole('button', { name })
}

describe('tự mở màn sau thanh toán', () => {
  it('shop có Viettel + đơn hoàn tất → mở; đơn chờ QR / shop không có plugin / đơn đã qua màn → không', async () => {
    const o = await sell()
    expect(afterPayEinvoiceOrder(o, true, null)).toBe(o)
    expect(afterPayEinvoiceOrder(o, false, null)).toBeNull()
    expect(afterPayEinvoiceOrder(o, true, o.id)).toBeNull()
    expect(afterPayEinvoiceOrder({ ...o, status: 'awaiting_payment' }, true, null)).toBeNull()
    expect(afterPayEinvoiceOrder(null, true, null)).toBeNull()
  })

  it('hồ sơ khách lúc bán (MST, email, địa chỉ, tên công ty) đi theo đơn → màn điền sẵn khách của đơn', async () => {
    const c = db.customers[0]!
    const extra = customerInvoiceInfo({ taxCode: ' 0101234567 ', email: 'kt@cty.vn', address: '', companyName: 'Cty A' })
    expect(extra).toEqual({ taxCode: '0101234567', email: 'kt@cty.vn', companyName: 'Cty A' })
    const draft = buildDraft({ id: uuidv7(), lines: [], customer: { id: c.id, name: c.name, phone: c.phone, ...extra } } as never, { businessDate: '2026-11-19', shiftId: 's', minTotal: 0 } as never, { mode: 'cash', cashGiven: 0 })
    expect(draft.customer).toEqual({ partnerId: c.id, ...extra })
    const o = await sell({ partnerId: c.id, ...extra, address: '5 Phố Khách' })
    expect(o.customer).toMatchObject({ id: c.id, taxCode: '0101234567', email: 'kt@cty.vn', address: '5 Phố Khách' })
    open(o, { onPrint: () => {} })
    await ready()
    await waitFor(() => expect(input('Mã số thuế / CCCD').value).toBe('0101234567'))
    expect(input('Email nhận hoá đơn').value).toBe('kt@cty.vn')
    expect(input('Địa chỉ').value).toBe('5 Phố Khách')
    expect(input('Tên khách hàng (người mua)').value).toBe(c.name)
    expect(input('Số điện thoại').value).toBe(c.phone)
  })
})

describe('tra mã số thuế', () => {
  it('nhập MST doanh nghiệp, bấm Tra cứu → tự điền + khoá Tên công ty, Địa chỉ; nhãn "Khách lẻ" bị dọn', async () => {
    const o = await sell()
    open(o, { onPrint: () => {} })
    await ready()
    type('Tên khách hàng (người mua)', 'Khách lẻ')
    type('Mã số thuế / CCCD', '0101234567')
    fireEvent.click(screen.getByRole('button', { name: /Tra cứu/ }))
    await waitFor(() => expect(input('Tên công ty').value).toBe('CÔNG TY TNHH THỬ NGHIỆM'))
    expect(input('Địa chỉ').value).toBe('1 Phố Thử, Hà Nội')
    expect(input('Tên công ty').readOnly).toBe(true)
    expect(input('Địa chỉ').readOnly).toBe(true)
    expect(input('Tên khách hàng (người mua)').value).toBe('')
  })

  it('doanh nghiệp ngừng hoạt động → cảnh báo; mã 12 số không tra; mã 10 / 12 / 13 số hợp lệ', async () => {
    expect((await lookupTaxCode('0109999999')).warning).toMatch(/Ngừng hoạt động/)
    expect(await lookupTaxCode('001099012345')).toMatchObject({ found: false, warning: expect.stringMatching(/căn cước/) })
    expect((await lookupTaxCode('12345')).error).toMatch(/10 số, 12 số/)
    for (const v of ['0101234567', '001099012345', '0101234567001', '0101234567-001']) expect(validTaxCode(v)).toBe(true)
    expect(validTaxCode('01012345678')).toBe(false)
  })
})

describe('luật bắt buộc — báo đỏ đúng ô, không gửi', () => {
  it('MST có nhưng tên là "Khách lẻ" / thiếu địa chỉ; CCCD 12 số thiếu email', async () => {
    const o = await sell()
    const onPrint = vi.fn()
    open(o, { onPrint })
    const send = await ready()
    type('Mã số thuế / CCCD', '0101234567')
    type('Tên khách hàng (người mua)', 'Khách lẻ')
    fireEvent.click(send)
    expect(await screen.findByText(/không được để "Khách lẻ"/)).toBeInTheDocument()
    expect(input('Tên khách hàng (người mua)')).toHaveAttribute('aria-invalid', 'true')
    type('Tên khách hàng (người mua)', 'Nguyễn An')
    fireEvent.click(send)
    expect(await screen.findByText(/phải nhập Địa chỉ/)).toBeInTheDocument()
    type('Mã số thuế / CCCD', '001099012345')
    type('Địa chỉ', '1 Phố')
    fireEvent.click(send)
    expect(await screen.findByText(/phải nhập Email/)).toBeInTheDocument()
    expect(onPrint).not.toHaveBeenCalled()
    expect(db.einvoices.size).toBe(0)
  })
})

describe('Gửi thuế & in bill — in trước, phát hành ngầm', () => {
  it('CCCD 12 số + email: bill in ngay, màn đóng; hoá đơn phát hành ngầm, email PDF tới khách, báo Zalo', async () => {
    const o = await sell()
    const onPrint = vi.fn()
    const onClose = vi.fn()
    open(o, { onPrint, onClose })
    const send = await ready()
    type('Mã số thuế / CCCD', '001099012345')
    type('Tên khách hàng (người mua)', 'Nguyễn Thị Mai')
    type('Địa chỉ', '1 Phố Thử')
    type('Email nhận hoá đơn', 'mai@example.test')
    fireEvent.click(send)
    expect(onPrint).toHaveBeenCalledTimes(1)
    expect(onClose).toHaveBeenCalledTimes(1)
    const id = ledgerOf(o)
    await waitFor(() => expect(db.einvoices.get(id)?.state).toBe('done'))
    expect(db.einvoices.get(id)!.buyer).toMatchObject({ customer_tax_code: '001099012345', customer_name: 'Nguyễn Thị Mai', customer_email: 'mai@example.test' })
    await waitFor(() => expect(db.einvoiceEmails).toEqual([{ saleLedgerId: id, to: 'mai@example.test' }]))
    await waitFor(() => expect(db.zaloNotifies).toEqual([expect.objectContaining({ saleLedgerId: id, taxState: 'sent', clientError: '' })]))
    expect(db.orders.get(o.id)!.invoiceBuyer).toMatchObject({ taxCode: '001099012345', email: 'mai@example.test' })
  })

  it('không MST, không email → phát hành "Bán cho người tiêu dùng", không gửi email', async () => {
    const o = await sell()
    open(o, { onPrint: () => {} })
    fireEvent.click(await ready())
    await waitFor(() => expect(db.einvoices.get(ledgerOf(o))?.state).toBe('done'))
    await waitFor(() => expect(db.zaloNotifies).toHaveLength(1))
    expect(db.einvoiceEmails).toEqual([])
  })

  // [2026-12-05 08:40 AM Võ Hoàng] Chốt 01/12: phát hành ngay tại quầy — không còn "Hủy gửi thuế"; Esc / bấm ngoài không hoãn (đóng góp)
  it('sau thanh toán: không có nút "Hủy gửi thuế", Esc / bấm ra ngoài KHÔNG đóng, không in, không báo Zalo hoãn', async () => {
    const o = await sell()
    const onPrint = vi.fn()
    const onClose = vi.fn()
    open(o, { onPrint, onClose })
    await ready()
    expect(screen.queryByRole('button', { name: /Hủy gửi thuế/ })).toBeNull()
    expect(screen.queryByRole('button', { name: 'Close' })).toBeNull()
    expect(screen.queryByRole('button', { name: /lỗi kỹ thuật/ })).toBeNull()
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' })
    await new Promise((r) => setTimeout(r, 50))
    expect(onClose).not.toHaveBeenCalled()
    expect(onPrint).not.toHaveBeenCalled()
    expect(screen.getByRole('dialog')).toBeInTheDocument()
    expect(db.zaloNotifies).toEqual([])
    expect(db.einvoices.size).toBe(0)
    // Người mua để trống → Enter phát hành "Khách lẻ".
    fireEvent.click(screen.getByRole('button', { name: /In bill \(Enter\)/ }))
    expect(onPrint).toHaveBeenCalledTimes(1)
    await waitFor(() => expect(db.einvoices.get(ledgerOf(o))?.state).toBe('done'))
    expect(db.einvoices.get(ledgerOf(o))!.buyer).toEqual({})
  })

  it('mở tay (từ màn Đơn hàng): Esc / nút Đóng vẫn đóng được, không in', async () => {
    const o = await sell()
    const onClose = vi.fn()
    open(o, { onClose })
    await ready(/^Gửi thuế$/)
    fireEvent.keyDown(screen.getByRole('dialog'), { key: 'Escape' })
    await waitFor(() => expect(onClose).toHaveBeenCalledTimes(1))
    fireEvent.click(screen.getByRole('button', { name: 'Đóng' }))
    expect(onClose).toHaveBeenCalledTimes(2)
    expect(db.einvoices.size).toBe(0)
  })

  it('lỗi kỹ thuật (không đọc được đơn): chỉ khi đó mới có "In bill & đóng" — in bill, đóng, không báo Zalo', async () => {
    const o = await sell()
    server.use(http.get(einvoiceSaleUrl(), () => HttpResponse.json({ message: 'x' }, { status: 500 })))
    const onPrint = vi.fn()
    const onClose = vi.fn()
    open(o, { onPrint, onClose })
    const btn = await screen.findByRole('button', { name: /In bill & đóng \(lỗi kỹ thuật\)/ })
    fireEvent.click(btn)
    expect(onPrint).toHaveBeenCalledTimes(1)
    expect(onClose).toHaveBeenCalledTimes(1)
    expect(db.zaloNotifies).toEqual([])
  })

  // [2027-01-02 Võ Hoàng] G9c: mất mạng tới website + shop bật hàng chờ → vẫn điền người mua, Enter in bill, hoá đơn xếp hàng chờ trên máy (đóng góp)
  it('G9c mất mạng: hàng chờ bật → form người mua, Enter in bill + xếp hàng chờ trên máy; tắt → như cũ (nút lỗi kỹ thuật)', async () => {
    const o = await sell()
    server.use(http.get(einvoiceSaleUrl(), () => HttpResponse.error()))
    const w = window as unknown as { __POS_BOOT__?: Record<string, unknown> }
    const before = w.__POS_BOOT__
    localStorage.clear()
    try {
      w.__POS_BOOT__ = { ...before, einvoiceQueue: true }
      const onPrint = vi.fn()
      const onClose = vi.fn()
      const v = open(o, { onPrint, onClose })
      await screen.findByText(/hoá đơn điện tử sẽ được phát hành sau/i)
      expect(screen.queryByRole('button', { name: /lỗi kỹ thuật/ })).toBeNull()
      type('Mã số thuế / CCCD', '079123456789')
      type('Tên khách hàng (người mua)', 'Nguyễn An')
      type('Địa chỉ', '1 Phố')
      fireEvent.click(screen.getByRole('button', { name: /In bill \(Enter\)/ }))
      expect(onPrint).not.toHaveBeenCalled() // CCCD thiếu email → luật người mua chặn như khi có mạng
      type('Email nhận hoá đơn', 'a@b.vn')
      fireEvent.click(screen.getByRole('button', { name: /In bill \(Enter\)/ }))
      expect(onPrint).toHaveBeenCalledTimes(1)
      expect(onClose).toHaveBeenCalledTimes(1)
      expect(deviceInvoices()).toMatchObject([{ orderId: o.id, code: o.code, customer: { customer_tax_code: '079123456789', customer_email: 'a@b.vn' } }])
      v.unmount()

      w.__POS_BOOT__ = { ...before, einvoiceQueue: false }
      open(o, { onPrint: vi.fn() })
      expect(await screen.findByRole('button', { name: /In bill & đóng \(lỗi kỹ thuật\)/ })).toBeTruthy()
    } finally {
      w.__POS_BOOT__ = before
      localStorage.clear()
    }
  })

  it('"Tổng thanh toán (gồm VAT)" = tiền hàng chưa VAT + thuế GTGT = số khách trả', async () => {
    const o = await sell()
    open(o, { onPrint: () => {} })
    await ready()
    const net = o.lines.reduce((t, l) => t + l.amount, 0)
    const vat = o.lines.reduce((t, l) => t + l.taxAmount, 0)
    expect(vat).toBeGreaterThan(0)
    expect(screen.getByText('Tổng thanh toán (gồm VAT)')).toBeInTheDocument()
    expect(screen.getByTestId('einvoice-total')).toHaveTextContent(formatVnd(net + vat))
    expect(screen.getByTestId('einvoice-total')).toHaveTextContent(formatVnd(o.total))
    expect(screen.getByText('Tiền hàng chưa VAT').nextSibling).toHaveTextContent(formatVnd(net))
  })

  it('tự gửi lại (lần trước dở dang) mang đúng dòng đã bỏ chọn như lần đầu', async () => {
    const o = await sell()
    const id = (await einvoice.sale(o.id)).saleLedgerId!
    db.einvoices.set(id, { state: 'cqt_error', buyer: {}, excluded: [] })
    const r = await sendTaxInBackground({ order: o, saleLedgerId: id, buyer: {}, customer: { customer_name: 'An' }, excludedItemIds: [90001, 90002] })
    expect(r, JSON.stringify(r)).toMatchObject({ ok: true })
    expect(db.einvoiceRetries).toEqual([{ saleLedgerId: id, excluded: [90001, 90002] }])
    expect(db.einvoices.get(id)).toMatchObject({ state: 'done', excluded: [90001, 90002], buyer: { customer_name: 'An' } })
  })

  // [2027-01-02 Võ Hoàng] G9c: phát hành ngầm gặp mất mạng tới website + shop bật hàng chờ → xếp hàng chờ trên máy kèm dòng bỏ, không báo lỗi gửi thuế (đóng góp)
  it('G9c phát hành ngầm mất mạng: hàng chờ bật → hàng chờ trên máy; website trả queued → báo phát hành sau', async () => {
    const o = await sell()
    const id = (await einvoice.sale(o.id)).saleLedgerId!
    const w = window as unknown as { __POS_BOOT__?: Record<string, unknown> }
    const before = w.__POS_BOOT__
    localStorage.clear()
    try {
      w.__POS_BOOT__ = { ...before, einvoiceQueue: true }
      server.use(http.post(/\/einvoice\/\d+\/issue/, () => HttpResponse.error()))
      const r = await sendTaxInBackground({ order: o, saleLedgerId: id, buyer: { excludedSkus: ['X1'] }, customer: { customer_name: 'An' }, excludedItemIds: [90001] })
      expect(r).toMatchObject({ ok: true, queued: true })
      expect(deviceInvoices()).toMatchObject([{ orderId: o.id, excludedItemIds: [90001], excludedSkus: ['X1'], customer: { customer_name: 'An' } }])
      expect(db.zaloNotifies).toEqual([])

      server.use(http.post(/\/einvoice\/\d+\/issue/, () => HttpResponse.json({ queued: true, status: 'auto', queue_id: 1, message: 'Chưa kết nối được nhà cung cấp hoá đơn — hoá đơn vào hàng chờ.' })))
      const q = await sendTaxInBackground({ order: o, saleLedgerId: id, buyer: {}, customer: {}, excludedItemIds: [] })
      expect(q).toMatchObject({ ok: true, queued: true })
      expect(db.einvoices.get(id)?.state).not.toBe('done')
    } finally {
      w.__POS_BOOT__ = before
      localStorage.clear()
    }
  })

  // [2026-12-16 02:50 PM Võ Hoàng] NGHIEM-THU — NT-BH-129: đơn chờ kế toán phát hành — cùng màn, In bill → lưu ngầm người mua, KHÔNG phát hành (đóng góp)
  it('đơn chờ kế toán phát hành: lưu người mua + dòng bỏ vào đơn, không phát hành hoá đơn', async () => {
    const o = await sell()
    const id = (await einvoice.sale(o.id)).saleLedgerId!
    const held = { ...o, einvoiceHold: { status: 'waiting' } } as Order
    const r = await sendTaxInBackground({ order: held, saleLedgerId: id, buyer: { name: 'Lan', taxCode: '0101234567', address: 'HN', excludedSkus: [] }, customer: { customer_name: 'Lan' }, excludedItemIds: [] })
    expect(r).toMatchObject({ ok: true, nothingToSend: true })
    expect(db.einvoices.get(id)?.state).not.toBe('done')
    await waitFor(() => expect(db.orders.get(o.id)!.invoiceBuyer).toMatchObject({ name: 'Lan', taxCode: '0101234567' }))
  })

  it('đơn chờ kế toán phát hành vẫn tự mở màn Khách xuất hoá đơn sau thanh toán', async () => {
    const o = await sell()
    expect(afterPayEinvoiceOrder({ ...o, einvoiceHold: { status: 'waiting' } } as Order, true, null)?.id).toBe(o.id)
  })

  it('hàng chính dưới 24 tháng: bấm lần 1 cảnh báo, lần 2 mới gửi', async () => {
    const o = await sell()
    db.under24Skus.add(o.lines[0]!.sku)
    const onPrint = vi.fn()
    open(o, { onPrint })
    const send = await ready()
    fireEvent.click(send)
    expect(await screen.findByText(/sữa dưới 24 tháng/)).toBeInTheDocument()
    expect(onPrint).not.toHaveBeenCalled()
    fireEvent.click(send)
    expect(onPrint).toHaveBeenCalledTimes(1)
    await waitFor(() => expect(db.einvoices.get(ledgerOf(o))?.state).toBe('done'))
    await waitFor(() => expect(db.orders.get(o.id)!.invoiceBuyer?.under24Confirmed).toBe(true))
  })

  it('Viettel báo sai MST → mở lại form sửa (onBuyerError kèm câu báo); sửa xong phát hành lại', async () => {
    const o = await sell()
    db.badBuyerTaxCodes.add('0101234567')
    const onBuyerError = vi.fn()
    const r = open(o, { onPrint: () => {}, onBuyerError })
    const send = await ready()
    type('Mã số thuế / CCCD', '0101234567')
    type('Tên khách hàng (người mua)', 'Nguyễn An')
    type('Địa chỉ', '1 Phố')
    fireEvent.click(send)
    // Đơn trả về kèm người mua vừa gõ — màn mở lại từ đơn này (thử thật 19/11: trước đây trả đơn cũ, form mở lại trống).
    await waitFor(() =>
      expect(onBuyerError).toHaveBeenCalledWith(
        expect.objectContaining({ id: o.id, invoiceBuyer: expect.objectContaining({ taxCode: '0101234567', name: 'Nguyễn An', address: '1 Phố' }) }),
        expect.stringMatching(/từ chối thông tin người mua/),
      ),
    )
    expect(db.einvoices.get(ledgerOf(o))).toBeUndefined()
    // Mở lại (màn bán gọi lại EinvoiceDialog với ĐÚNG đơn onBuyerError trả về + câu báo): thu ngân vừa gõ gì vẫn còn đủ.
    r.unmount()
    const [reopen, message] = onBuyerError.mock.calls[0]! as [Order, string]
    render(
      <QueryClientProvider client={new QueryClient()}>
        <EinvoiceDialog order={reopen} message={message} onClose={() => {}} />
      </QueryClientProvider>,
    )
    expect(await screen.findByText(/từ chối thông tin người mua/)).toBeInTheDocument()
    const again = await ready(/^Gửi thuế$/)
    await waitFor(() => expect(input('Mã số thuế / CCCD').value).toBe('0101234567'))
    expect(input('Tên khách hàng (người mua)').value).toBe('Nguyễn An')
    expect(input('Địa chỉ').value).toBe('1 Phố')
    type('Mã số thuế / CCCD', '0109999999')
    fireEvent.click(again)
    await waitFor(() => expect(db.einvoices.get(ledgerOf(o))?.state).toBe('done'))
    expect(db.einvoices.get(ledgerOf(o))!.buyer.customer_tax_code).toBe('0109999999')
  })
})
