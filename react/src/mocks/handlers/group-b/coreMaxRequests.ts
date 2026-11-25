// [2026-11-25 Võ Hoàng] Giả API phiếu đăng ký tồn max MH17 của Core kế toán cho 2 màn Đăng ký max (nhóm coreMaxRequests) (đóng góp)
import { http } from 'msw'
import { CORE_BASE, apiUrl } from '@/api/client'
import type { MaxRequest, MaxRequestInput, MaxRequestItem, MaxSuggestRow } from '@/api/maxRequests'
import { db } from '../../db'
import { fail, guard, ok } from '../../respond'

// 🧪 Máy thật: Core kế toán apps/api/src/phan-he/mua-hang/ton-max-routes.ts (khuôn { ok, data }); chạy kế toán thật thì để
// `coreMaxRequests` trong VITE_API_REAL. Bản giả theo đúng luật của saveMaxRequest / cancelMaxRequest: hàng có sẵn phải có mã trong danh
// mục, không trùng mã; hàng mới lập ở chi nhánh cha; phiếu đã duyệt / đã huỷ không sửa; thiếu Idempotency-Key khi lập → lỗi.

const u = (path: string) => apiUrl(path, CORE_BASE)

type BranchNode = { code: string; name: string; level: '' | 'branch' | 'shop'; parentCode: string | null }
const BRANCHES: BranchNode[] = [
  { code: 'CN01', name: 'Chi nhánh 01', level: 'branch', parentCode: null },
  { code: 'CN02', name: 'Shop 2', level: 'shop', parentCode: 'CN01' },
  { code: 'CN03', name: 'Shop 3', level: 'shop', parentCode: 'CN01' },
]
const SUGGEST: Record<string, MaxSuggestRow[]> = {
  CN02: [
    { key: '100021001', sku: '100021001', name: 'Biomil Plus 1 400g', unit: 'Lon', currentMax: 30, suggestedMax: 36, avgPerDay: 1.2, windowDays: 30, proposedMax: 36 },
    { key: '100021002', sku: '100021002', name: 'Biomil Plus 1 800g', unit: 'Lon', currentMax: 12, suggestedMax: 12, avgPerDay: 0.4, windowDays: 30, proposedMax: 12 },
  ],
}

let seq = 0
let store: MaxRequest[] = []
/** Thân yêu cầu ghi đã nhận (test đọc). */
export const maxRequestCalls: { method: string; path: string; body: unknown; idempotencyKey: string | null }[] = []

function make(over: Partial<MaxRequest> & Pick<MaxRequest, 'kind' | 'branchCode' | 'items'>): MaxRequest {
  seq++
  const b = BRANCHES.find((x) => x.code === over.branchCode)
  const at = '2026-11-25T02:00:00.000Z'
  return {
    id: String(seq), code: `DKM2611-${String(seq).padStart(4, '0')}`, branchName: b?.name ?? '', parentCode: b?.level === 'shop' ? (b.parentCode ?? '') : b?.code ?? '',
    status: 'draft', title: `Đăng ký tồn max ${b?.name ?? over.branchCode}`, note: '', source: 'pos', itemCount: over.items.length,
    unlinked: over.items.filter((i) => !i.sku).length, pendingApply: 0, createdBy: 'Thu ngân A', approvedBy: '', approvedAt: null, createdAt: at, updatedAt: at, ...over,
  }
}

export function resetMaxRequestMock() {
  seq = 0
  maxRequestCalls.length = 0
  store = [
    make({ kind: 'existing', branchCode: 'CN02', status: 'submitted', title: 'Max tháng 11', createdBy: 'Kế toán Lan', source: 'erp',
      items: [{ key: '100021001', sku: '100021001', name: 'Biomil Plus 1 400g', unit: 'Lon', currentMax: 30, proposedMax: 40, note: 'Tết' }] }),
    make({ kind: 'existing', branchCode: 'CN02', title: 'Nháp của tôi', items: [{ key: '100021002', sku: '100021002', name: 'Biomil Plus 1 800g', currentMax: 12, proposedMax: 18 }] }),
    make({ kind: 'existing', branchCode: 'CN03', status: 'approved', title: 'Max shop 3', createdBy: 'Thu ngân B', items: [{ key: '100021001', sku: '100021001', name: 'Biomil Plus 1 400g', proposedMax: 9 }] }),
    make({ kind: 'new_item', branchCode: 'CN01', status: 'submitted', title: 'Hàng Meiji mới', createdBy: 'Mua hàng',
      items: [{ key: 'm1', sku: '', name: 'Meiji Step 800g', nccSku: '4902705', unit: 'Hộp', maxByShop: { CN02: 6, CN03: 4 } }] }),
    make({ kind: 'new_item', branchCode: 'CN01', status: 'draft', title: 'Hàng shop 3', createdBy: 'Thu ngân B', items: [{ key: 'm2', sku: '', name: 'Sữa lạ', maxByShop: { CN03: 2 } }] }),
  ]
}
resetMaxRequestMock()

const invalid = (message: string) => fail('VALIDATION_ERROR', undefined, message, 422)

/** Phiếu hàng mới gửi từ shop: kế toán lưu ở chi nhánh cha của shop. */
function toParent(body: MaxRequestInput): MaxRequestInput {
  const b = BRANCHES.find((x) => x.code === body.branchCode)
  return body.kind === 'new_item' && b?.level === 'shop' && b.parentCode ? { ...body, branchCode: b.parentCode } : body
}

function check(body: MaxRequestInput): string | null {
  const b = BRANCHES.find((x) => x.code === body.branchCode)
  if (!b) return `Không có chi nhánh ${body.branchCode}`
  if (!Array.isArray(body.items) || !body.items.length) return 'Phiếu phải có ít nhất một mặt hàng'
  if (body.items.some((i) => (i.proposedMax ?? 0) < 0)) return 'Max đề nghị không âm'
  if (body.kind === 'new_item' && b.level === 'shop') {
    // Như kế toán (MH17, 25/11): phiếu hàng mới gửi từ shop — mỗi dòng có max của chính shop, không ghi max shop khác.
    if (!b.parentCode) return `${b.code} chưa xếp vào chi nhánh cha (MH15) — chưa lập được phiếu hàng mới`
    const noMax = body.items.find((i) => i.maxByShop?.[b.code] === undefined)
    if (noMax) return `Dòng "${noMax.name || noMax.key}" chưa nhập max của shop ${b.code}`
    const other = body.items.find((i) => Object.keys(i.maxByShop ?? {}).some((x) => x !== b.code))
    if (other) return `Phiếu hàng mới lập từ shop ${b.code} chỉ ghi max của chính shop đó (dòng "${other.name || other.key}")`
  } else if (body.kind === 'new_item' && b.level !== 'branch') return 'Phiếu hàng mới lập ở chi nhánh cha (bảng mặt hàng × shop)'
  if (body.kind === 'existing') {
    const missing = body.items.find((i) => !i.sku)
    if (missing) return `Phiếu mã có sẵn: dòng "${missing.name || missing.key}" chưa có mã — hàng chưa có mã thì lập phiếu hàng mới`
    const dup = body.items.find((i, k) => body.items.findIndex((x) => x.sku === i.sku) !== k)
    if (dup) return `Mã ${dup.sku} có 2 dòng trong phiếu`
    const bad = body.items.find((i) => !db.productsBySku.has(i.sku))
    if (bad) return `Mã ${bad.sku} chưa có trong danh mục mặt hàng`
  }
  return null
}

const currentOf = (branch: string, sku: string) => SUGGEST[branch]?.find((r) => r.sku === sku)?.currentMax ?? 0
const withCurrent = (body: MaxRequestInput): MaxRequestItem[] =>
  body.kind === 'existing' ? body.items.map((i) => ({ ...i, currentMax: currentOf(body.branchCode, i.sku) })) : body.items

async function readBody(request: Request, method: string) {
  const body = (await request.json().catch(() => null)) as MaxRequestInput | null
  maxRequestCalls.push({ method, path: new URL(request.url).pathname.replace(/^.*\/api\/v1/, ''), body, idempotencyKey: request.headers.get('Idempotency-Key') })
  return body
}

export const coreMaxRequestHandlers = [
  http.get(u('/stock/max-requests/suggest'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const code = new URL(request.url).searchParams.get('branchCode') ?? ''
    const b = BRANCHES.find((x) => x.code === code)
    if (!b) return invalid(`Không có chi nhánh ${code}`)
    return ok(SUGGEST[code] ?? [])
  }),
  http.get(u('/stock/max-requests'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const q = new URL(request.url).searchParams
    const status = q.get('status')?.split(',').filter(Boolean)
    const kind = q.get('kind')
    const branch = q.get('branchCode')
    const rows = store
      .filter((r) => !status?.length || status.includes(r.status))
      .filter((r) => !kind || r.kind === kind)
      .filter((r) => !branch || r.branchCode === branch || r.parentCode === branch)
    return ok([...rows].reverse())
  }),
  http.get(u('/stock/max-requests/:id'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const r = store.find((x) => x.id === params.id)
    return r ? ok(r) : fail('NOT_FOUND', undefined, 'Không tìm thấy phiếu đăng ký tồn max', 404)
  }),
  http.post(u('/stock/max-requests'), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = await readBody(request, 'POST')
    if (!request.headers.get('Idempotency-Key')) return invalid('Thiếu Idempotency-Key')
    if (!body) return invalid('Thân yêu cầu không hợp lệ')
    const err = check(body)
    if (err) return invalid(err)
    const saved = toParent(body)
    const r = make({ kind: saved.kind, branchCode: saved.branchCode, items: withCurrent(body), status: body.submit ? 'submitted' : 'draft', title: body.title || undefined, note: body.note, source: body.source })
    store.push(r)
    return ok(r, { status: 201 })
  }),
  http.put(u('/stock/max-requests/:id'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const body = await readBody(request, 'PUT')
    const i = store.findIndex((x) => x.id === params.id)
    if (i < 0) return fail('NOT_FOUND', undefined, 'Không tìm thấy phiếu đăng ký tồn max', 404)
    if (!body) return invalid('Thân yêu cầu không hợp lệ')
    const cur = store[i]!
    if (cur.status === 'cancelled') return fail('CONFLICT', undefined, 'Phiếu đã huỷ', 409)
    if (cur.status === 'approved' && body.kind === 'existing') return fail('CONFLICT', undefined, 'Phiếu đã duyệt (max đã ghi) — lập phiếu mới để đổi', 409)
    const err = check(body)
    if (err) return invalid(err)
    const items = withCurrent(body)
    store[i] = { ...cur, kind: body.kind, branchCode: toParent(body).branchCode, title: body.title || cur.title, note: body.note || cur.note, items, itemCount: items.length,
      unlinked: items.filter((x) => !x.sku).length, status: cur.status === 'approved' ? cur.status : body.submit ? 'submitted' : 'draft', updatedAt: '2026-11-25T03:00:00.000Z' }
    return ok(store[i])
  }),
  http.post(u('/stock/max-requests/:id/cancel'), async ({ request, params }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    await readBody(request, 'POST')
    const i = store.findIndex((x) => x.id === params.id)
    if (i < 0) return fail('NOT_FOUND', undefined, 'Không tìm thấy phiếu đăng ký tồn max', 404)
    if (store[i]!.status === 'approved' && store[i]!.kind === 'existing') return fail('CONFLICT', undefined, 'Phiếu đã duyệt (max đã ghi) — sửa max ở màn Tồn max', 409)
    store[i] = { ...store[i]!, status: 'cancelled' }
    return ok(store[i])
  }),
]
