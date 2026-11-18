// [2026-11-18 Võ Hoàng] NGHIEM-THU — NT-BH-029: nút "Tạo khách" đi module thật — kiểm SĐT / tên, trùng SĐT mở khách cũ (đóng góp)
import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { db, resetDb } from '@/mocks/db'
import { server } from '@/mocks/node'
import { setLatency, setScenarios } from '@/mocks/scenarios'
import { exchangeTicket } from './auth'
import { ApiError } from './client'
import { checkNewCustomer } from './hooks/backoffice'

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(async () => {
  resetDb()
  setScenarios([])
  setLatency(0)
  await exchangeTicket('test-ticket')
})

describe('NT-BH-029 — kiểm khách mới (GET /pos/customers/check)', () => {
  it('SĐT mới → new, khách mã = SĐT để chọn ngay (vào danh mục cùng đơn đầu)', async () => {
    const r = await checkNewCustomer('0901000029', 'Chị Lan')
    expect(r).toMatchObject({ status: 'new', customer: { id: '0901000029', name: 'Chị Lan', phone: '0901000029' } })
  })
  it('SĐT đã có → exists + khách cũ + câu báo', async () => {
    const old = db.customers[0]!
    const r = await checkNewCustomer(old.phone, 'Tên khác')
    expect(r.status).toBe('exists')
    expect(r.customer.id).toBe(old.id)
    expect(r.message).toContain(`đã thuộc khách ${old.name}`)
  })
  it('SĐT sai dạng / thiếu tên → lỗi, không tạo', async () => {
    const n = db.customers.length
    await expect(checkNewCustomer('12345', 'A')).rejects.toBeInstanceOf(ApiError)
    await expect(checkNewCustomer('0901000030', ' ')).rejects.toThrow('Thiếu tên khách')
    expect(db.customers.length).toBe(n)
  })
})
