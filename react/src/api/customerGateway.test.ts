// [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — thêm khách trên máy bán không cần đơn (đóng góp)
import { HttpResponse, http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { ApiError } from './client'
import { addCustomer, customerGatewayUrl, toCartCustomer, validateNewCustomer } from './customerGateway'

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => resetDb())
afterEach(() => server.resetHandlers())

describe('kiểm form thêm khách', () => {
  it('tên, SĐT bắt buộc; SĐT +84 / 84 / có dấu cách đổi về 0…; địa chỉ, MST tuỳ chọn', () => {
    expect(validateNewCustomer({ name: '  Chị Lan ', phone: '+84 912 345 678' }))
      .toEqual({ ok: true, value: { name: 'Chị Lan', phone: '0912345678', address: '', taxCode: '' } })
    expect(validateNewCustomer({ name: 'A', phone: '84912345678', address: ' 12 Lê Lợi ', taxCode: '0101234567-001' }))
      .toEqual({ ok: true, value: { name: 'A', phone: '0912345678', address: '12 Lê Lợi', taxCode: '0101234567-001' } })
    expect(validateNewCustomer({ name: '', phone: '0912345678' })).toMatchObject({ ok: false, field: 'name' })
    expect(validateNewCustomer({ name: 'A', phone: '' })).toMatchObject({ ok: false, field: 'phone' })
    expect(validateNewCustomer({ name: 'A', phone: '091234567' })).toMatchObject({ ok: false, field: 'phone' })
    expect(validateNewCustomer({ name: 'A', phone: '1912345678' })).toMatchObject({ ok: false, field: 'phone' })
    expect(validateNewCustomer({ name: 'A', phone: '0912345678', taxCode: '12345' })).toMatchObject({ ok: false, field: 'taxCode' })
    expect(validateNewCustomer({ name: 'x'.repeat(201), phone: '0912345678' })).toMatchObject({ ok: false, field: 'name' })
  })

  it('khách trả về → khách của giỏ: chỉ mang MST / email / địa chỉ khi có', () => {
    expect(toCartCustomer({ id: '0912345678', name: 'A', phone: '0912345678', address: '', taxCode: '', email: '', orderCount: 0, lastOrderAt: null }))
      .toEqual({ id: '0912345678', name: 'A', phone: '0912345678', birthday: null, memberLevel: null })
    expect(toCartCustomer({ id: 'K1', name: 'B', phone: '0900000000', address: 'HN', taxCode: '0101234567', email: 'b@x.vn', orderCount: 2 }))
      .toMatchObject({ id: 'K1', taxCode: '0101234567', email: 'b@x.vn', address: 'HN' })
  })
})

describe('gọi WP POST tgs-pos/v1/customers', () => {
  it('khách mới: tạo, id = SĐT; gửi lại cùng SĐT → "Khách đã có", không tạo thêm', async () => {
    const n = db.customers.length
    const r = await addCustomer({ name: 'Khách thử', phone: '0399000111', address: '1 Hàng Bài', taxCode: '' })
    expect(r).toMatchObject({ existed: false, source: 'new', customer: { id: '0399000111', name: 'Khách thử', phone: '0399000111', address: '1 Hàng Bài' } })
    expect(db.customers).toHaveLength(n + 1)
    const again = await addCustomer({ name: 'Tên khác', phone: '0399000111', address: '', taxCode: '' })
    expect(again).toMatchObject({ existed: true, customer: { id: '0399000111', name: 'Khách thử' } })
    expect(again.message).toContain('Khách đã có')
    expect(db.customers).toHaveLength(n + 1)
  })

  it('SĐT của khách đang có → trả khách cũ (existed)', async () => {
    const old = db.customers[0]!
    const r = await addCustomer({ name: 'Ai đó', phone: old.phone, address: '', taxCode: '' })
    expect(r.existed).toBe(true)
    expect(r.customer.id).toBe(old.id)
  })

  it('gửi JSON kèm cookie; lỗi WP (422 / 502) thành ApiError có câu báo và ô lỗi', async () => {
    let contentType: string | null = null
    server.use(http.post(customerGatewayUrl(), ({ request }) => {
      contentType = request.headers.get('content-type')
      return HttpResponse.json({ code: 'invalid', message: 'SĐT khách phải có 10 số', data: { status: 422, details: { field: 'phone' } } }, { status: 422 })
    }))
    const err = await addCustomer({ name: 'A', phone: '0912345678', address: '', taxCode: '' }).catch((e: unknown) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect((err as ApiError).status).toBe(422)
    expect((err as ApiError).message).toContain('SĐT khách phải có 10 số')
    expect((err as ApiError).details).toEqual({ field: 'phone' })
    expect(contentType).toContain('application/json')

    server.use(http.post(customerGatewayUrl(), () => HttpResponse.json({ code: 'ketoan_error', message: 'Phần mềm kế toán báo: lỗi', data: { status: 502 } }, { status: 502 })))
    const e2 = await addCustomer({ name: 'A', phone: '0912345678', address: '', taxCode: '' }).catch((e: unknown) => e)
    expect((e2 as ApiError).status).toBe(502)
    expect((e2 as ApiError).message).toContain('Phần mềm kế toán báo')
  })
})
