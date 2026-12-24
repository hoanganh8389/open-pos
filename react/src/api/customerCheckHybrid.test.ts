// [2026-12-23] RULE-4-F1 (chủ chốt 23/12): bản hybrid không còn MSW. Máy bán trong vỏ WP (gốc API = module pos của kế toán …/api/v1/m)
// gọi GET /pos/customers/check thẳng tới kế toán thật — đúng gốc, đúng tham số, kèm phiên Core và chi nhánh. Không dựng MSW ở test này:
// fetch bị thay bằng hàm ghi lại yêu cầu, nên nếu còn đường nào đi dữ liệu giả thì test thấy ngay.
import { readFileSync } from 'node:fs'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const KETOAN = 'https://ketoan.example.test/api/v1/m'

type Seen = { url: URL; init: RequestInit | undefined }
let seen: Seen[] = []

function reply(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

async function loadAsWpShell() {
  vi.resetModules()
  ;(window as unknown as { __POS_BOOT__: unknown }).__POS_BOOT__ = { basename: '/pos', apiBase: KETOAN, ticket: null, branchCode: 'MAU01' }
  const client = await import('./client')
  const session = await import('./session')
  const hooks = await import('./hooks/backoffice')
  session.useSession.setState({ accessToken: 'core-jwt', branchCode: 'MAU01' })
  return { ...client, checkNewCustomer: hooks.checkNewCustomer }
}

beforeEach(() => {
  seen = []
})
afterEach(() => {
  vi.unstubAllGlobals()
  delete (window as unknown as { __POS_BOOT__?: unknown }).__POS_BOOT__
  vi.resetModules()
})

describe('bản hybrid: "+ Tạo khách" gọi module pos kế toán thật (không MSW)', () => {
  it('đúng gốc kế toán, đúng đường, SĐT + tên + chi nhánh; mang phiên Core', async () => {
    vi.stubGlobal('fetch', vi.fn(async (input: string, init?: RequestInit) => {
      seen.push({ url: new URL(input), init })
      return reply(200, { ok: true, data: { status: 'new', customer: { id: '0911222333', name: 'Khách Thử', phone: '0911222333', address: '', taxCode: '', email: '', orderCount: 0, lastOrderAt: null }, message: 'Khách mới Khách Thử (0911222333) — chọn vào đơn; vào danh mục đối tượng khi đơn đầu tiên được nhận' } })
    }))
    const { KETOAN_MODULE, checkNewCustomer } = await loadAsWpShell()
    expect(KETOAN_MODULE).toBe(true)
    const r = await checkNewCustomer('0911222333', 'Khách Thử')
    expect(r.status).toBe('new')
    expect(seen).toHaveLength(1)
    const { url, init } = seen[0]!
    expect(url.origin + url.pathname).toBe(`${KETOAN}/pos/customers/check`)
    expect(Object.fromEntries(url.searchParams)).toEqual({ phone: '0911222333', name: 'Khách Thử', branch: 'MAU01' })
    expect(init?.method).toBe('GET')
    expect((init?.headers as Record<string, string>).Authorization).toBe('Bearer core-jwt')
  })

  it('SĐT đã có: trả nguyên khách cũ + câu báo của kế toán', async () => {
    const old = { id: 'KH-9', name: 'Chị Lan', phone: '0912345678', address: '', taxCode: '', email: '', orderCount: 3, lastOrderAt: null }
    vi.stubGlobal('fetch', vi.fn(async () => reply(200, { ok: true, data: { status: 'exists', customer: old, message: 'SĐT 0912345678 đã thuộc khách Chị Lan (KH-9) — không tạo mới, mở khách này' } })))
    const { checkNewCustomer } = await loadAsWpShell()
    await expect(checkNewCustomer('0912345678', 'Lan')).resolves.toEqual({ status: 'exists', customer: old, message: 'SĐT 0912345678 đã thuộc khách Chị Lan (KH-9) — không tạo mới, mở khách này' })
  })

  it('403 của kế toán (vé không có pos:sell) → ApiError 403, không thành công giả', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => reply(403, { ok: false, error: { code: 'FORBIDDEN', message: 'Thiếu quyền pos:sell' } })))
    const { ApiError, checkNewCustomer } = await loadAsWpShell()
    const err = await checkNewCustomer('0911222333', 'A').catch((e: unknown) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect((err as InstanceType<typeof ApiError>).status).toBe(403)
  })

  it('422 kiểm dữ liệu của kế toán → ApiError giữ câu máy chủ', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => reply(422, { ok: false, error: { code: 'VALIDATION_ERROR', message: 'SĐT khách phải có 10 số, bắt đầu bằng 0 (dạng Việt Nam)', details: { reason: 'POS_BAD_PHONE', field: 'phone' } } })))
    const { checkNewCustomer } = await loadAsWpShell()
    await expect(checkNewCustomer('12345', 'A')).rejects.toMatchObject({ status: 422, serverMessage: 'SĐT khách phải có 10 số, bắt đầu bằng 0 (dạng Việt Nam)' })
  })
})

describe('bản hybrid không nạp MSW', () => {
  it('main.tsx chỉ nạp @/mocks/browser khi không phải hybrid / real (Vite bỏ hẳn nhánh lúc build)', () => {
    const main = readFileSync('src/main.tsx', 'utf8')
    const gate = main.match(/if \(([^)]*)\) \{\s*const \{ startMockApi \} = await import\('@\/mocks\/browser'\)/)
    expect(gate?.[1]).toBe("import.meta.env.VITE_API_MODE !== 'hybrid' && import.meta.env.VITE_API_MODE !== 'real'")
  })

  it('GET /pos/customers/check nằm trong POS_MODULE_ROUTES (chạy mock có chọn posModule thật cũng đi kế toán)', async () => {
    const { POS_MODULE_ROUTES } = await import('@/mocks/handlers')
    expect(POS_MODULE_ROUTES).toContainEqual(['GET', '/pos/customers/check'])
  })
})
