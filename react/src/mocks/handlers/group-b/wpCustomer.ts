// [2026-11-21 Võ Hoàng] NT-BH-035 §3.6 — giả endpoint WP thêm khách không cần đơn (đóng góp)
import { HttpResponse, http } from 'msw'
import { customerGatewayUrl, validateNewCustomer } from '@/api/customerGateway'
import type { Customer } from '@/api/types'
import { db } from '../../db'
import { findByPhone } from './customers'

// 🧪 Máy thật: tgs_pos POST /wp-json/tgs-pos/v1/customers → cầu nối kế toán → core.partner.upsert (mã = SĐT). Trả lời theo khuôn
// REST của WP (không bọc ok / data). Chạy WP thật thì để `wpCustomer` trong VITE_API_REAL.

export const wpCustomerHandlers = [
  http.post(customerGatewayUrl(), async ({ request }) => {
    const b = (await request.json().catch(() => null)) as Record<string, string> | null
    const check = validateNewCustomer(b ?? {})
    if (!check.ok) return HttpResponse.json({ code: 'invalid', message: check.message, data: { status: 422, details: { field: check.field } } }, { status: 422 })
    const existing = findByPhone(check.value.phone)
    if (existing) {
      return HttpResponse.json({
        customer: existing, existed: true, source: 'ketoan', localSaved: false,
        message: `Khách đã có: SĐT ${existing.phone} thuộc khách ${existing.name} (${existing.id}) — không tạo mới, đã chọn khách này`,
      })
    }
    const v = check.value
    const c: Customer = { id: v.phone, name: v.name, phone: v.phone, address: v.address, taxCode: v.taxCode, email: '', orderCount: 0, lastOrderAt: null }
    db.customers.push(c)
    return HttpResponse.json({ customer: c, existed: false, source: 'new', localSaved: true, message: `Đã thêm khách ${c.name} (${c.phone})` })
  }),
]
