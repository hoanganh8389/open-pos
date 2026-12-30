// [2026-11-25 Võ Hoàng] Kiểm các màn thay trang phụ: chính sách (Core), Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo (đóng góp)
import { HttpResponse, http } from 'msw'
import { afterAll, afterEach, beforeAll, beforeEach, describe, expect, it } from 'vitest'
import { ApiError, CORE_BASE, request } from '@/api/client'
import { useSession } from '@/api/session'
import type { CorePolicy, CorePolicyList, CskhRow } from '@/api/types'
import { wpRest, wpRestUrl } from '@/api/wpRest'
import { tabTarget } from '@/features/sale/legacy/pageTabs'
import { db, resetDb } from '@/mocks/db'
import { resetWpBackoffice } from '@/mocks/handlers/group-b/wpBackoffice'
import { server } from '@/mocks/node'
import { boardView, dayLabel, heightClass, hourBars, lastOrderText, minutesText, step, widthClass } from './activityLog'
import { birthday, cskhSheetRows, customerCount, totalQty, viDateTime } from './cskhRows'
import { contractTitle, describePolicy, expiryOf, kindLabel, policyNames, policyProducts, policyRow, policySheetRows, policySkus, policyView, runningAt, searchPolicies, splitReason } from './policyRows'

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterAll(() => server.close())
beforeEach(() => {
  resetDb()
  resetWpBackoffice()
})
afterEach(() => server.resetHandlers())

const policy = (over: Partial<CorePolicy>): CorePolicy => ({
  policyKey: 'K', policyId: 'P', version: 1, ruleContract: 'sale.promo.combo@1', scope: {}, effectiveFrom: null, effectiveTo: null, contentHash: 'h', params: {}, ...over,
})

describe('chính sách bán hàng (Core) → dòng bảng', () => {
  it('tên khuôn luật bỏ hậu tố bản; khuôn lạ giữ nguyên mã', () => {
    expect(contractTitle('sale.program.gift@1')).toBe('Chương trình bán — tặng hàng')
    expect(contractTitle('sale.promo.combo@2')).toBe('Combo')
    expect(contractTitle('x.y@1')).toBe('x.y@1')
  })

  it('tả nội dung theo tham số từng khuôn', () => {
    expect(describePolicy('sale.program.gift@1', { sku: 'A', buyQty: 2, giftSku: 'B', giftQty: 1 })).toBe('Mua 2 A tặng 1 B')
    expect(describePolicy('sale.program.gift@1', { sku: 'A', giftQty: 1, giftSku: null })).toBe('Mua 1 A tặng 1 A')
    expect(describePolicy('sale.program.discount@1', { sku: 'A', discountPct: 10 })).toBe('A: giảm 10%')
    expect(describePolicy('sale.promo.buy_x_get_y@1', { buy: { sku: 'A', qty: 3 }, get: { sku: 'B', qty: 1 } })).toBe('Mua 3 A tặng 1 B')
    expect(describePolicy('sale.promo.order_gift@1', { tiers: [{ minOrder: 500000, gifts: [{ sku: 'G', qty: 2 }] }] })).toMatch(/^đơn từ .*500\.000.* tặng 2 G$/)
    expect(describePolicy('sale.promo.combo@1', { items: [{ sku: 'A', qty: 1 }, { sku: 'B', qty: 2 }], discountPct: 5 })).toBe('1 A + 2 B: giảm 5%')
    expect(describePolicy('sale.promo.cheapest_free@1', { buyQty: 3, skus: ['A', 'B'] })).toBe('Mua 3 món bất kỳ trong 2 mã, tặng món rẻ nhất')
    expect(describePolicy('sale.promo.combo@1', null)).toBe('')
  })

  it('cột của trang cũ suy từ tham số: áp đồng thời, ngày, giờ, thứ, hoá đơn từ, chi nhánh', () => {
    const r = policyRow(policy({
      ruleContract: 'sale.promo.order_discount@1', scope: { branchCodes: ['CN01'] }, effectiveFrom: '2026-11-15',
      params: { exclusive: true, tiers: [{ minOrder: 500000, pct: 10 }], conditions: { timeFrom: '17:00', timeTo: '19:00', weekdays: [6, 7], minOrderAmount: 500000 } },
    }))
    expect(r).toMatchObject({ stackable: false, dateLimited: true, timeLimited: true, weekdayLimited: true, minOrder: 500000, branchLimited: true, validity: '15/11/2026 – không hạn' })
    expect(r.conditions).toContain('giờ 17:00–19:00')
    expect(r.conditions).toContain('thứ T7, CN')
    expect(r.scope).toBe('CN CN01')
    const plain = policyRow(policy({ params: { items: [{ sku: 'A', qty: 1 }], comboPrice: 1000 } }))
    expect(plain).toMatchObject({ stackable: true, dateLimited: false, timeLimited: false, weekdayLimited: false, minOrder: 0, branchLimited: false, validity: 'Không hạn', scope: 'Mọi chi nhánh' })
  })

  it('bản không đọc được nội dung thì nói rõ, không giấu', () => {
    expect(policyRow(policy({ params: null, problem: 'bản không có nội dung' })).description).toBe('Không đọc được nội dung: bản không có nội dung')
  })

  it('SKU lấy từ mọi chỗ trong tham số; tìm bỏ dấu, theo mã, SKU, nội dung', () => {
    expect(policySkus({ sku: 'A', giftSku: 'B', skus: ['C', 'A'], items: [{ sku: 'D' }], buy: { sku: 'E' }, get: { sku: 'F' }, tiers: [{ gifts: [{ sku: 'G' }] }] })).toEqual(['A', 'B', 'C', 'D', 'E', 'F', 'G'])
    const rows = [
      policyRow(policy({ policyKey: 'CTKM-SUA', ruleContract: 'sale.program.gift@1', params: { sku: 'SUA-001', giftQty: 1 } })),
      policyRow(policy({ policyKey: 'COMBO-BIM', params: { items: [{ sku: 'BIM-02', qty: 1 }], comboPrice: 1 } })),
    ]
    expect(searchPolicies(rows, 'bim-02').map((r) => r.policy.policyKey)).toEqual(['COMBO-BIM'])
    expect(searchPolicies(rows, 'TANG HANG').map((r) => r.policy.policyKey)).toEqual(['CTKM-SUA'])
    expect(searchPolicies(rows, '  ')).toHaveLength(2)
    const sheet = policySheetRows(rows)
    expect(sheet[0]![1]).toBe('Mã chính sách')
    expect(sheet[0]).toEqual(['STT', 'Mã chính sách', 'Tên chương trình', 'Mô tả', 'Điều kiện', 'Áp dụng đồng thời', 'Theo ngày', 'Theo giờ', 'Theo thứ', 'Hoá đơn từ', 'Phạm vi', 'Hiệu lực', 'Bản'])
    expect(sheet[1]).toEqual([1, 'CTKM-SUA', '', '', '', 'x', '', '', '', 0, 'Mọi chi nhánh', 'Không hạn', 1])
  })

  // [2026-12-03 Võ Hoàng] Chốt 03/12: tên + mô tả BH18, chỉ chương trình đang chạy, câu tả khuôn bản 2 (trước ra "Mua null tặng null") (đóng góp)
  it('khuôn bản 2: Mua X tặng Y nhiều mã / nhiều combo / quà lựa chọn, giá riêng từng mã, combo bộ sản phẩm', () => {
    expect(contractTitle('sale.promo.price_lines@2')).toBe('Giá riêng từng mã')
    expect(describePolicy('sale.promo.buy_x_get_y@2', {
      buy: { mode: 'each', items: [{ qty: 2, sku: 'R1B' }] }, get: { choose: 1, options: [{ qty: 1, sku: 'R1Q' }] },
      combos: [
        { buy: { mode: 'each', items: [{ qty: 2, sku: 'R1B' }] }, get: { choose: 1, options: [{ qty: 1, sku: 'R1Q' }] } },
        { buy: { mode: 'each', items: [{ qty: 1, sku: 'R1C' }] }, get: { choose: 1, options: [{ qty: 1, sku: 'R1Q2' }] } },
      ],
    })).toBe('Mua 2 R1B tặng 1 R1Q; Mua 1 R1C tặng 1 R1Q2')
    expect(describePolicy('sale.promo.buy_x_get_y@2', {
      buy: { qty: 3, mode: 'any', items: [{ sku: 'A' }, { sku: 'B' }] }, get: { choose: 1, options: [{ qty: 1, sku: 'G1' }, { qty: 1, sku: 'G2' }] },
    })).toBe('Mua 3 sản phẩm bất kỳ trong A, B tặng chọn 1 trong 1 G1 / 1 G2')
    expect(describePolicy('sale.promo.price_lines@2', { basis: 'qty', lines: [{ pct: 10, sku: 'R1A' }, { sku: 'R1B', unitPrice: 9000, unit: { name: 'Thùng', ratio: 48 } }] }))
      .toMatch(/^R1A: giảm 10%; R1B \(Thùng\): giá 9\.000/)
    expect(describePolicy('sale.promo.pool_combo@2', { skus: ['A', 'B', 'C'], combo: { minDistinct: 2, pct: 5 } })).toBe('Mua đủ 2 mã khác nhau trong bộ 3 mã: giảm 5%')
    expect(policySkus({ buy: { items: [{ sku: 'A' }] }, get: { options: [{ sku: 'G' }] }, combos: [{ buy: { items: [{ sku: 'C' }] }, get: { options: [{ sku: 'H' }] } }], lines: [{ sku: 'L' }] }))
      .toEqual(['L', 'A', 'G', 'C', 'H'])
  })

  // [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 2: dữ liệu cho thẻ chính sách (đóng góp)
  it('thẻ: nhãn loại ngắn, hạn còn N ngày / sắp hết hạn, khung giờ / thứ / khách, tên sản phẩm, tìm theo tên sản phẩm', () => {
    expect(kindLabel('sale.program.discount@1', { sku: 'A', discountPct: 10 })).toBe('Giảm %')
    expect(kindLabel('sale.program.discount@1', { sku: 'A', salePrice: 9000 })).toBe('Giá đặc biệt')
    expect(kindLabel('sale.program.discount@1', { sku: 'A', discountAmount: 2000 })).toBe('Giảm tiền')
    expect(kindLabel('sale.promo.price_lines@2', { lines: [{ sku: 'A', pct: 5 }, { sku: 'B', pct: 10 }] })).toBe('Giảm %')
    expect(kindLabel('sale.promo.price_lines@2', { lines: [{ sku: 'A', pct: 5 }, { sku: 'B', unitPrice: 1 }] })).toBe('Giá đặc biệt')
    expect(kindLabel('sale.promo.buy_x_get_y@2', {})).toBe('Mua X tặng Y')
    expect(kindLabel('sale.promo.order_gift@1', {})).toBe('Tặng quà theo đơn')
    expect(kindLabel('sale.promo.combo@1', { comboPrice: 200000 })).toBe('Combo giá cố định')
    expect(describePolicy('sale.promo.tiered@1', { basis: 'qty', tiers: [{ min: 2, pct: 5 }, { min: 5, pct: 10 }] })).toBe('Mua từ 2 sản phẩm giảm 5%; từ 5 sản phẩm giảm 10%')

    expect(expiryOf('2026-12-31', '2026-12-23')).toEqual({ text: 'đến 31/12 · còn 8 ngày', soon: false })
    expect(expiryOf('2026-12-26', '2026-12-23')).toEqual({ text: 'đến 26/12 · còn 3 ngày', soon: true })
    expect(expiryOf('2026-12-23', '2026-12-23')).toEqual({ text: 'đến 23/12 · hết hôm nay', soon: true })
    expect(expiryOf('', '2026-12-23')).toEqual({ text: 'Không thời hạn', soon: false })

    const r = policyRow(policy({
      ruleContract: 'sale.program.discount@1',
      params: { sku: 'OT-01', discountPct: 10, validTo: '2026-12-25', exclusive: true, conditions: { timeFrom: '08:00', timeTo: '11:00', weekdays: [1, 7], memberLevels: ['Vàng'], birthdayMonth: true } },
    }))
    expect(r).toMatchObject({ kind: 'Giảm %', to: '2026-12-25', timeText: '08:00–11:00', weekdayText: 'T2, CN', customerText: 'Khách hạng Vàng · Khách trong tháng sinh nhật', stackable: false })
    const plain = policyRow(policy({ params: { items: [{ sku: 'A', qty: 1 }], comboPrice: 1 } }))
    expect(plain).toMatchObject({ timeText: '', weekdayText: '', customerText: '', to: '' })

    const names = new Map([['OT-01', 'Ớt tươi']])
    expect(policyProducts(['OT-01', 'X'], names)).toEqual([{ sku: 'OT-01', name: 'Ớt tươi' }, { sku: 'X', name: '' }])
    expect(searchPolicies([r, plain], 'ot tuoi', names)).toEqual([r])
    expect(searchPolicies([r, plain], 'ot tuoi')).toEqual([])
  })

  it('tên + mô tả: lý do phát hành "tên — mô tả"; bản ngừng / bản không lý do lấy của bản trước', () => {
    expect(splitReason('Mua 2 tặng 1 — Áp mọi chi nhánh')).toEqual({ name: 'Mua 2 tặng 1', note: 'Áp mọi chi nhánh' })
    expect(splitReason('Chỉ có tên')).toEqual({ name: 'Chỉ có tên', note: '' })
    const names = policyNames([
      { policyId: 'p1', policyKey: 'K1', versions: [{ version: 1, reason: 'Tên A — Mô tả A' }, { version: 2, reason: 'Ngừng khuyến mại từ 2026-11-27' }, { version: 3, reason: null }] },
      { policyId: 'p2', policyKey: 'K2', versions: [{ version: 1, reason: null }] },
    ])
    expect(names.get('p1@1')).toEqual({ name: 'Tên A', note: 'Mô tả A' })
    expect(names.get('p1@2')).toEqual({ name: 'Tên A', note: 'Mô tả A' })
    expect(names.get('p1@3')).toEqual({ name: 'Tên A', note: 'Mô tả A' })
    expect(names.has('p2@1')).toBe(false)
    const row = policyRow(policy({ policyId: 'p1', version: 2, policyKey: 'K1' }), names)
    expect(row).toMatchObject({ name: 'Tên A', note: 'Mô tả A' })
    expect(searchPolicies([row], 'mo ta a')).toHaveLength(1)
  })

  it('chỉ chương trình đang chạy tại ngày chọn: chưa tới ngày bắt đầu / đã hết hạn / đã ngừng (validTo hôm trước) thì ẩn', () => {
    const at = '2026-12-03'
    expect(runningAt(policy({ effectiveFrom: '2026-11-28', params: {} }), at)).toBe(true)
    expect(runningAt(policy({ effectiveFrom: '2026-12-04', params: {} }), at)).toBe(false)
    expect(runningAt(policy({ effectiveTo: '2026-12-02', params: {} }), at)).toBe(false)
    expect(runningAt(policy({ params: { validFrom: '2026-12-05' } }), at)).toBe(false)
    expect(runningAt(policy({ params: { validFrom: '2026-11-27', validTo: '2026-11-26' } }), at)).toBe(false)
    expect(runningAt(policy({ params: { validTo: '2026-12-03' } }), at)).toBe(true)
    expect(runningAt(policy({ params: null, problem: 'x' }), at)).toBe(true)
  })

  it('GET /policies của Core (giả): lọc chi nhánh, chương trình không giới hạn chi nhánh luôn có', async () => {
    db.tokens.set('t-chinh-sach', { userId: 'u1', expiresAt: Date.now() + 60_000 })
    useSession.setState({ accessToken: 't-chinh-sach' })
    const all = (await request<CorePolicyList>('/policies', { base: CORE_BASE, query: { at: '2026-11-25', channel: 'pos', domain: 'sale' } })).data
    const cn02 = (await request<CorePolicyList>('/policies', { base: CORE_BASE, query: { at: '2026-11-25', branch: 'CN02' } })).data
    expect(all.asOf).toBe('2026-11-25')
    expect(all.items.length).toBeGreaterThan(cn02.items.length)
    expect(cn02.items.every((p) => !p.scope.branchCodes?.length || p.scope.branchCodes.includes('CN02'))).toBe(true)
  })
})

describe('sổ chăm sóc khách hàng', () => {
  const row = (over: Partial<CskhRow>): CskhRow => ({ sale_ledger_id: 1, pbh: 'P1', ngay: '2026-11-20 09:05:00', sku: 'A', ten: 'Hàng A', qty: 2, dvt: 'Hộp', kh_ten: 'Lan', kh_dt: '0901', kh_dchi: '', kh_ns: '', ghi_chu: '', ...over })

  it('định dạng ngày giờ, ngày sinh; đếm khách theo SĐT; cộng số lượng; Excel', () => {
    expect(viDateTime('2026-11-20 09:05:00')).toBe('20/11/2026 09:05')
    expect(birthday('0000-00-00')).toBe('')
    expect(birthday('2024-05-02')).toBe('02/05/2024')
    const rows = [row({}), row({ sku: 'B', qty: 1.5 }), row({ kh_dt: '', kh_ten: 'Minh', qty: 1 })]
    expect(customerCount(rows)).toBe(2)
    expect(totalQty(rows)).toBe(4.5)
    expect(cskhSheetRows(rows)[1]).toEqual([1, 'P1', '20/11/2026 09:05', 'A', 'Hàng A', 2, 'Hộp', 'Lan', '0901', '', '', ''])
  })

  it('GET tgs-pos/v1/cskh (giả) theo khoảng ngày', async () => {
    const r = await wpRest.get<{ from: string; to: string; rows: CskhRow[] }>('/cskh', { from: '2026-11-20', to: '2026-11-21' })
    expect(r).toMatchObject({ from: '2026-11-20', to: '2026-11-21' })
    expect(r.rows[0]!.ngay.startsWith('2026-11-21')).toBe(true)
  })
})

describe('nhật ký hoạt động', () => {
  it('thanh tỉ lệ làm tròn bậc 5 %, có giá trị thì ít nhất một vạch', () => {
    expect(step(0)).toBe(0)
    expect(step(1)).toBe(1)
    expect(step(52)).toBe(10)
    expect(step(250)).toBe(20)
    expect(widthClass(100)).toBe('w-full')
    expect(heightClass(50)).toBe('h-[50%]')
  })

  it('định dạng thời lượng, ngày, đơn gần nhất', () => {
    expect(minutesText(0)).toBe('—')
    expect(minutesText(45)).toBe('45 phút')
    expect(minutesText(65)).toBe('1h05')
    expect(dayLabel('2026-11-24')).toBe('24/11 T3')
    expect(lastOrderText('2026-11-24 15:30:00')).toBe('24/11 15:30')
    expect(lastOrderText('')).toBe('Chưa có')
  })

  it('cột khung giờ 6h–23h, cao theo giờ đông nhất', () => {
    const bars = hourBars([{ hour: 5, events: 99, orders: 0 }, { hour: 8, events: 10, orders: 2 }, { hour: 9, events: 5, orders: 0 }])
    expect(bars.map((b) => b.hour)).toEqual([8, 9])
    expect(bars[0]).toMatchObject({ eventsPct: 100, ordersPct: 20 })
  })

  it('các shop khác: 15 dòng đầu, ghim shop mình nếu nằm ngoài', () => {
    const shop = (i: number, mine = false) => ({ blogId: i, siteCode: `CN${i}`, name: `S${i}`, minutes: 100 - i, hours: 1, events: 1, mine })
    const rows = Array.from({ length: 20 }, (_, i) => shop(i, i === 18))
    const v = boardView({ shopCount: 20, builtAt: '', rows, me: rows[18]! }, false)
    expect(v.rows).toHaveLength(15)
    expect(v.hidden).toBe(5)
    expect(v.pinned?.blogId).toBe(18)
    expect(boardView({ shopCount: 20, builtAt: '', rows, me: rows[18]! }, true).pinned).toBeNull()
  })

  it('GET tgs-pos/v1/activity-log (giả) lọc loại thao tác', async () => {
    const r = await wpRest.get<{ log: { rows: { action: string }[] } }>('/activity-log', { to: '2026-11-25', act: 'login' })
    expect(r.log.rows.map((x) => x.action)).toEqual(['login'])
  })
})

describe('cài đặt, giao diện, đào tạo (REST website)', () => {
  it('lưu thông tin cửa hàng rồi đọc lại', async () => {
    const saved = await wpRest.post<{ storeName: string; storePhone: string; siteName: string }>('/settings', { storeName: 'TGS Hoàn Kiếm', storePhone: '0243' })
    expect(saved).toMatchObject({ storeName: 'TGS Hoàn Kiếm', storePhone: '0243', siteName: 'Shop Hoàn Kiếm' })
    expect(await wpRest.get('/settings')).toMatchObject({ storeName: 'TGS Hoàn Kiếm' })
  })

  it('lưu giao diện; khoá lạ về mặc định', async () => {
    expect(await wpRest.post('/shop-theme', { theme: 'trung_thu' })).toMatchObject({ saved: 'trung_thu', label: 'Trung Thu' })
    expect(await wpRest.post('/shop-theme', { theme: 'khong-co' })).toMatchObject({ saved: 'mac_dinh' })
  })

  it('bài đào tạo', async () => {
    const r = await wpRest.get<{ items: { title: string }[] }>('/training')
    expect(r.items[0]!.title).toBe('Bán hàng tại quầy')
  })

  it('lỗi REST của WP → ApiError mang mã, câu báo của website', async () => {
    server.use(http.get(wpRestUrl('/settings'), () => HttpResponse.json({ code: 'rest_forbidden', message: 'Tài khoản không được dùng máy bán ở cửa hàng này.', data: { status: 403 } }, { status: 403 })))
    const err = await wpRest.get('/settings').catch((e: unknown) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect(err).toMatchObject({ status: 403, code: 'rest_forbidden' })
  })
})

describe('menu máy bán mở màn React thay trang cũ', () => {
  it.each([
    ['pos-selling-policies', 'selling-policies'],
    ['pos-cskh-log', 'cskh-log'],
    ['pos-activity-log', 'activity-log'],
    ['pos-settings', 'settings'],
    ['pos-shop-theme', 'shop-theme'],
    ['pos-training', 'training'],
  ])('%s → %s', (slug, route) => {
    expect(tabTarget(`http://localhost/${slug}/`, 'http://localhost')).toEqual({ route })
  })
})

// [2026-12-24 10:02 AM Võ Hoàng] Góp ý 24/12: nội dung chương trình theo loại (bảng giảm giá / combo / mức theo đơn / tóm tắt) (đóng góp)
describe('policyView — hiển thị theo loại', () => {
  it('giảm giá từng mã: bảng mã | mức giảm', () => {
    const v = policyView('sale.promo.price_lines@2', { lines: [{ sku: 'A', pct: 10 }, { sku: 'B', unitPrice: 90000, unit: { name: 'Thùng' } }] })
    expect(v.headline).toBe('Giảm giá · 2 sản phẩm')
    expect(v.products).toEqual([{ sku: 'A', value: '−10%' }, { sku: 'B', value: 'Giá 90.000 (Thùng)' }])
    expect(policyView('sale.program.discount@1', { sku: 'A', discountAmount: 5000 }).products).toEqual([{ sku: 'A', value: '−5.000 / sp' }])
  })
  it('mua X tặng Y: combo, tặng chọn 1 trong nhiều món, mua bất kỳ', () => {
    const v = policyView('sale.promo.buy_x_get_y@2', {
      maxGiftQty: 3,
      combos: [
        { buy: { items: [{ sku: 'A', qty: 2 }] }, get: { choose: 1, options: [{ sku: 'G1', qty: 1 }, { sku: 'G2', qty: 1 }] } },
        { buy: { mode: 'any', qty: 3, items: [{ sku: 'B' }, { sku: 'C' }] }, get: { options: [{ sku: 'G3', qty: 1 }] } },
      ],
    })
    expect(v.headline).toBe('Mua tặng · 2 combo')
    expect(v.combos[0]).toEqual({ buy: [{ sku: 'A', qty: 2 }], buyAny: null, get: [{ sku: 'G1', qty: 1 }, { sku: 'G2', qty: 1 }], choose: 1, reward: '' })
    expect(v.combos[1]).toMatchObject({ buyAny: 3, choose: 0, get: [{ sku: 'G3', qty: 1 }] })
    expect(v.summary).toEqual(['Tối đa 3 quà / đơn'])
    expect(policyView('sale.program.gift@1', { sku: 'A', buyQty: 2, giftSku: 'B', giftQty: 1 }).combos[0]).toMatchObject({ buy: [{ sku: 'A', qty: 2 }], get: [{ sku: 'B', qty: 1 }] })
    expect(policyView('sale.promo.combo@1', { items: [{ sku: 'A', qty: 1 }], comboPrice: 450000 }).combos[0]!.reward).toBe('Giá combo 450.000')
  })
  it('theo đơn: từng mức; loại khác: tóm tắt + danh sách sản phẩm', () => {
    expect(policyView('sale.promo.order_gift@1', { tiers: [{ minOrder: 500000, gifts: [{ sku: 'G', qty: 2 }] }] }).steps).toEqual([{ when: 'Đơn từ 500.000', then: '', gifts: [{ sku: 'G', qty: 2 }] }])
    expect(policyView('sale.promo.order_discount@1', { tiers: [{ minOrder: 500000, pct: 10, maxDiscount: 100000 }] }).steps[0]!.then).toBe('giảm 10% (tối đa 100.000)')
    const pool = policyView('sale.promo.pool_combo@2', { skus: ['A', 'B', 'C'], combo: { minDistinct: 2, pct: 5 } })
    expect(pool.summary).toEqual(['Mua đủ 2 mã khác nhau trong bộ 3 mã: giảm 5%'])
    expect(pool.products.map((p) => p.sku)).toEqual(['A', 'B', 'C'])
    const lowest = policyView('sale.promo.cheapest_free@1', { buyQty: 3, skus: ['A', 'B'] })
    expect(lowest.headline).toBe('Tặng món rẻ nhất · 2 sản phẩm')
    const tiered = policyView('sale.promo.tiered@1', { basis: 'qty', skus: ['A'], tiers: [{ min: 2, pct: 5 }] })
    expect(tiered.steps).toEqual([{ when: 'Mua từ 2 sản phẩm', then: '−5%', gifts: [] }])
  })
})

// [2026-12-24 05:20 PM Võ Hoàng] NGHIEM-THU — NT-BH-143/NT-BH-144: thẻ chương trình pool @3 nhiều mức và Combo giá cố định combo@2 (đóng góp)
describe('NT-BH-143 / NT-BH-144 — thẻ chương trình', () => {
  it('pool_combo@3: mỗi mức một dòng (combo trước, chưa đủ combo thì theo số lượng); giảm % hoặc tiền mỗi sản phẩm', () => {
    const p = { skus: ['A', 'B', 'C'], comboTiers: [{ minDistinct: 2, pct: 5 }, { minDistinct: 3, amountPerUnit: 6000 }], qtyTiers: [{ min: 2, pct: 10 }] }
    const v = policyView('sale.promo.pool_combo@3', p)
    expect(v.headline).toBe('Combo bộ sản phẩm · 3 sản phẩm')
    expect(v.steps).toEqual([
      { when: 'Mua đủ 2 mã khác nhau trong bộ', then: 'giảm 5%', gifts: [] },
      { when: 'Mua đủ 3 mã khác nhau trong bộ', then: 'giảm 6.000 mỗi sản phẩm', gifts: [] },
      { when: 'Chưa đủ combo: mỗi mã từ 2', then: 'giảm 10%', gifts: [] },
    ])
    expect(policyView('sale.promo.pool_combo@3', { ...p, only: 'qty' }).steps).toEqual([{ when: 'mỗi mã từ 2', then: 'giảm 10%', gifts: [] }])
    expect(describePolicy('sale.promo.pool_combo@3', p)).toBe('Mua đủ 2 mã khác nhau trong bộ 3 mã: giảm 5% (2 mức)')
    expect(kindLabel('sale.promo.pool_combo@3', p)).toBe('Combo bộ sản phẩm')
  })
  it('combo@2: mỗi bộ một dòng "Mua … → <tên bộ>: Giá combo X"; mã của mọi bộ để tìm / lọc', () => {
    const p = { bundles: [
      { code: 'BO1', name: 'Bí đỏ + thịt 500 g', price: 200000, items: [{ sku: 'BI', qty: 1 }, { sku: 'THIT', qty: 0.5, unit: { name: 'Kg', ratio: 1000 } }] },
      { code: 'BO2', name: 'Bí + hành', price: 65000, maxTimes: 1, items: [{ sku: 'BI', qty: 1 }, { sku: 'HANH', qty: 0.2, unit: { name: 'Kg', ratio: 1000 } }] },
    ] }
    const v = policyView('sale.promo.combo@2', p)
    expect(v.headline).toBe('Combo giá cố định · 2 bộ')
    expect(v.combos[0]).toEqual({ buy: [{ sku: 'BI', qty: 1 }, { sku: 'THIT', qty: 0.5, unit: 'Kg' }], buyAny: null, get: [], choose: 0, reward: 'Bí đỏ + thịt 500 g: Giá combo 200.000' })
    expect(v.combos[1]!.reward).toBe('Bí + hành: Giá combo 65.000 (tối đa 1 bộ / đơn)')
    expect(kindLabel('sale.promo.combo@2', p)).toBe('Combo giá cố định')
    expect(policySkus(p)).toEqual(['BI', 'THIT', 'HANH'])
    expect(describePolicy('sale.promo.combo@2', p)).toBe('Bí đỏ + thịt 500 g: 200.000; Bí + hành: 65.000')
  })
})
