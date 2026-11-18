import { http } from 'msw'
import { foldVietnamese, isFullPhone, matchesAllWords, normalizePhone } from '@tgs/pos-core'
import type { Customer, CustomerDraft, LoyaltyProgramDto } from '@/api/types'
import { db } from '../../db'
import { FAKE_LOYALTY, activeVouchersOf, customerLoyalty } from '../../fakeLoyalty'
import { fail, guard, ok, url } from '../../respond'
import { customerVouchers } from '../../fakeShopVouchers'

// 🧪 FAKE nhóm B (docs 06 §2.4). Bên giữ khách thật: Q17.

const LIMIT = 20

export function findByPhone(phone: string): Customer | undefined {
  const p = normalizePhone(phone)
  return db.customers.find((c) => c.phone === p)
}

export function createCustomer(d: CustomerDraft): Customer {
  const c: Customer = {
    id: `kh-${String(db.customers.length + 1).padStart(4, '0')}`,
    name: d.name.trim(),
    phone: normalizePhone(d.phone),
    address: d.address?.trim() ?? '',
    taxCode: d.taxCode?.trim() ?? '',
    email: d.email?.trim() ?? '',
    orderCount: 0,
    lastOrderAt: null,
  }
  db.customers.push(c)
  return c
}

export const customerHandlers = [
  http.get(url('/pos/customers'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const q = new URL(request.url).searchParams.get('q')?.trim() ?? ''
    // Không gõ gì (màn Khách hàng): khách mua gần nhất.
    if (!q) return ok<Customer[]>([...db.customers].sort((a, b) => (b.lastOrderAt ?? '').localeCompare(a.lastOrderAt ?? '')).slice(0, 50))
    const phone = normalizePhone(q)
    const byPhone = /^\d{3,}$/.test(phone)
    const hits = byPhone
      ? db.customers.filter((c) => c.phone.includes(phone)).sort((a, b) => Number(b.phone === phone) - Number(a.phone === phone))
      : db.customers.filter((c) => matchesAllWords(c.name, q)).sort((a, b) => Number(foldVietnamese(b.name).startsWith(foldVietnamese(q))) - Number(foldVietnamese(a.name).startsWith(foldVietnamese(q))))
    return ok<Customer[]>(hits.slice(0, LIMIT))
  }),

  http.get(url('/pos/loyalty/program'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    return ok<LoyaltyProgramDto>(FAKE_LOYALTY)
  }),

  http.get(url('/pos/customers/:id/loyalty'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const id = String(params.id)
    if (!db.customers.some((c) => c.id === id)) return fail('NOT_FOUND', { id }, 'Không tìm thấy khách', 404)
    return ok(customerLoyalty(id, db.loyalty.get(id) ?? [], new Date(), activeVouchersOf(db.vouchers, id)))
  }),

  http.get(url('/pos/loyalty/vouchers/:code'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const code = String(params.code).trim().toUpperCase()
    const v = db.vouchers.get(code)
    if (!v) return fail('NOT_FOUND', { code }, 'Không có voucher đổi điểm này', 404)
    return ok(v)
  }),

  // NT-BH-026: voucher TGS / hãng còn hạn của khách (máy thật: module voucher của kế toán); `code` = kiểm một mã khách đọc.
  http.get(url('/pos/vouchers/customer'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const q = new URL(request.url).searchParams
    const phone = q.get('phone') ?? db.customers.find((c) => c.id === q.get('customer'))?.phone ?? ''
    const code = q.get('code') ?? undefined
    return ok(customerVouchers({ phone, ...(code ? { code } : {}), skus: (q.get('skus') ?? '').split(',').filter(Boolean), total: Number(q.get('total') ?? 0) }))
  }),

  http.get(url('/pos/customers/lookup'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const phone = new URL(request.url).searchParams.get('phone') ?? ''
    const c = findByPhone(phone)
    return c ? ok(c) : fail('NOT_FOUND', { phone }, 'Chưa có khách với SĐT này', 404)
  }),

  // NT-BH-029: kiểm khách mới (máy thật: module pos — GET /api/v1/m/pos/customers/check). Không tạo gì: khách mới vào danh mục cùng đơn đầu tiên.
  http.get(url('/pos/customers/check'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const q = new URL(request.url).searchParams
    const phone = normalizePhone(q.get('phone') ?? '')
    const name = (q.get('name') ?? '').trim()
    if (!isFullPhone(phone)) return fail('VALIDATION_ERROR', { reason: 'POS_BAD_PHONE', field: 'phone' }, 'SĐT khách phải có 10 số, bắt đầu bằng 0 (dạng Việt Nam)')
    if (!name) return fail('VALIDATION_ERROR', { reason: 'POS_MISSING_NAME', field: 'name' }, 'Thiếu tên khách')
    const existing = findByPhone(phone)
    if (existing) return ok({ status: 'exists', customer: existing, message: `SĐT ${phone} đã thuộc khách ${existing.name} (${existing.id}) — không tạo mới, mở khách này` })
    return ok({
      status: 'new',
      customer: { id: phone, name, phone, address: '', taxCode: '', email: '', orderCount: 0, lastOrderAt: null },
      message: `Khách mới ${name} (${phone}) — chọn vào đơn; vào danh mục đối tượng khi đơn đầu tiên được nhận`,
    })
  }),

  http.post(url('/pos/customers'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const d = (await request.json().catch(() => null)) as CustomerDraft | null
    if (!d?.name?.trim()) return fail('VALIDATION_ERROR', { field: 'name' }, 'Thiếu tên khách')
    if (!isFullPhone(normalizePhone(d.phone ?? ''))) return fail('VALIDATION_ERROR', { field: 'phone' }, 'SĐT phải có 10 số, bắt đầu bằng 0')
    const existing = findByPhone(d.phone)
    if (existing) return fail('CONFLICT', { existing }, `SĐT ${existing.phone} đã là khách ${existing.name}`)
    return ok(createCustomer(d), { status: 201 })
  }),
]
