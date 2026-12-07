// [2026-11-25 Võ Hoàng] Giả các đường của màn thay trang phụ: chính sách (Core), Sổ CSKH, nhật ký, cài đặt, giao diện, đào tạo (đóng góp)
import { HttpResponse, http } from 'msw'
import { CORE_BASE, apiUrl } from '@/api/client'
import type {
  ActivityLogReport, CorePolicy, CorePolicyList, CskhReport, CskhRow, ShopThemeList, StoreSettings, TrainingList, WpKetoanOrder,
} from '@/api/types'
import { wpRestUrl } from '@/api/wpRest'
import { localBusinessDate } from '@/features/checkout/checkout'
import { guard, ok } from '../../respond'

// 🧪 Máy thật: chính sách đọc Core kế toán (GET /api/v1/policies, khuôn { ok, data }); các đường còn lại là REST tgs-pos/v1 của website
// (TGS_POS_Backoffice_Rest — khuôn REST của WP, không bọc ok / data). Chạy WP thật thì để `wpBackoffice` trong VITE_API_REAL; Core thật
// thì để `corePolicies`.

const FAKE_POLICIES: CorePolicy[] = [
  {
    policyKey: 'CTKM-SUA-TANG-BINH', policyId: '01JD0000000000000000000001', version: 2, ruleContract: 'sale.program.gift@1', ownerModule: 'ban-hang',
    store: 'module', scope: { branchCodes: [], channels: ['pos'] }, effectiveFrom: '2026-11-01', effectiveTo: '2026-12-31', contentHash: 'sha256:fake-gift-2',
    params: { sku: 'SUA-001', buyQty: 2, giftSku: 'BINH-01', giftQty: 1, repeat: true, validFrom: '2026-11-01', validTo: '2026-12-31' },
  },
  {
    policyKey: 'KM-GIO-VANG', policyId: '01JD0000000000000000000002', version: 1, ruleContract: 'sale.promo.order_discount@1', ownerModule: 'ban-hang',
    store: 'inline', scope: { branchCodes: ['CN01'] }, effectiveFrom: '2026-11-15', effectiveTo: null, contentHash: 'sha256:fake-gold-1',
    params: { priority: 0, exclusive: true, legalCapPct: 50, tiers: [{ minOrder: 500000, pct: 10, maxDiscount: 100000 }], conditions: { timeFrom: '17:00', timeTo: '19:00', weekdays: [6, 7], minOrderAmount: 500000 } },
  },
  {
    policyKey: 'COMBO-BIM-SUA', policyId: '01JD0000000000000000000003', version: 1, ruleContract: 'sale.promo.combo@1', ownerModule: 'ban-hang',
    store: 'inline', scope: {}, effectiveFrom: null, effectiveTo: null, contentHash: 'sha256:fake-combo-1',
    params: { priority: 0, exclusive: false, legalCapPct: 50, items: [{ sku: 'SUA-001', qty: 1 }, { sku: 'BIM-02', qty: 1 }], comboPrice: 450000 },
  },
]

const FAKE_REASONS: Record<string, string> = {
  'CTKM-SUA-TANG-BINH': 'Mua 2 hộp sữa tặng 1 bình — Áp dụng mọi chi nhánh tới hết năm',
  'KM-GIO-VANG': 'Giờ vàng cuối tuần',
}

const cskhRows = (day: string): CskhRow[] => [
  { sale_ledger_id: 101, pbh: 'BT-CN01-10001', ma_htsoft: '', ngay: `${day} 09:15:00`, sku: 'SUA-001', ten: 'Sữa bột Optimum Gold 3 800g', qty: 2, dvt: 'Hộp', kh_ma: '0901234567', kh_ten: 'Nguyễn Thị Lan', kh_dt: '0901234567', kh_dchi: '12 Lê Lợi, Q1', kh_ns: '2024-05-02', ghi_chu: '' },
  { sale_ledger_id: 101, pbh: 'BT-CN01-10001', ma_htsoft: '', ngay: `${day} 09:15:00`, sku: 'BIM-02', ten: 'Bỉm quần size L 54 miếng', qty: 1, dvt: 'Bịch', kh_ma: '0901234567', kh_ten: 'Nguyễn Thị Lan', kh_dt: '0901234567', kh_dchi: '12 Lê Lợi, Q1', kh_ns: '2024-05-02', ghi_chu: 'Giao chiều' },
  { sale_ledger_id: 102, pbh: 'BT-CN01-10002', ma_htsoft: '', ngay: `${day} 14:40:00`, sku: 'SUA-002', ten: 'Sữa tươi ít đường 180ml', qty: 12, dvt: 'Hộp', kh_ma: '0987654321', kh_ten: 'Trần Văn Minh', kh_dt: '0987654321', kh_dchi: '', kh_ns: '', ghi_chu: '' },
]

function activityLog(from: string, to: string, act: string): ActivityLogReport {
  const hours = Array.from({ length: 24 }, (_, h) => ({ hour: h, events: h >= 8 && h <= 20 ? 10 + ((h * 7) % 13) : 0, orders: h >= 8 && h <= 20 ? h % 4 : 0 }))
  const entries = [
    { time: `${to} 15:02:11`, user: 'Thu ngân 1', action: 'order_create', actionLabel: 'Tạo đơn hàng', device: 'Máy tính', detail: 'order_code: BT-CN01-10002' },
    { time: `${to} 08:01:40`, user: 'Thu ngân 1', action: 'login', actionLabel: 'Đăng nhập', device: 'Máy tính', detail: '' },
  ].filter((e) => !act || e.action === act)
  const shop = (blogId: number, siteCode: string, name: string, minutes: number, events: number, mine = false) => ({ blogId, siteCode, name, minutes, hours: Math.round(minutes / 6) / 10, events, mine })
  return {
    from, to, today: localBusinessDate(), logStart: '2026-08-23', announceFrom: '2026-08-23', maxDays: 31, shift: { start: 7, end: 21 },
    actionTypes: [{ key: 'login', label: 'Đăng nhập' }, { key: 'order_create', label: 'Tạo đơn hàng' }],
    band: { key: 'mid', label: 'Đều đặn', hint: 'Shop dùng phần mềm mới tương đương mặt bằng chung' },
    summary: {
      orders: 31, events: 182, lastOrderAt: `${to} 15:02:11`, peakHour: 15, minutes: 510, hours: 8.5, shiftHoursCovered: 11, shiftHoursTotal: 15, shiftPercent: 73,
      byHour: hours,
      byDay: [
        { date: to, orders: 31, events: 182, firstAt: '08:01', lastAt: '20:12', minutes: 510, hoursActive: 11 },
        ...(from < to ? [{ date: from, orders: 0, events: 0, firstAt: '', lastAt: '', minutes: 0, hoursActive: 0 }] : []),
      ],
    },
    goal: { today: 31, yesterday: 40, remaining: 9, reached: false, percent: 78 },
    board: {
      shopCount: 3, builtAt: `${to} 15:10:00`,
      rows: [shop(3, 'CN02', 'Shop Cầu Giấy', 640, 240), shop(2, 'CN01', 'Shop Hoàn Kiếm', 510, 182, true), shop(4, 'CN03', 'Shop Hà Đông', 120, 40)],
      me: shop(2, 'CN01', 'Shop Hoàn Kiếm', 510, 182, true),
    },
    log: { total: entries.length, counts: [{ action: 'order_create', label: 'Tạo đơn hàng', count: 31 }, { action: 'login', label: 'Đăng nhập', count: 2 }], rows: entries },
  }
}

const SETTINGS_DEFAULT: StoreSettings = { storeName: '', siteName: 'Shop Hoàn Kiếm', storePhone: '1900636605', storeHours: '7h - 21h30', storeWebsite: 'www.thegioisua.com', storeLogo: '/logo.webp' }
const THEMES_DEFAULT: ShopThemeList = {
  saved: 'mac_dinh', defaultKey: 'mac_dinh', siteName: 'Shop Hoàn Kiếm',
  themes: [
    { key: 'mac_dinh', label: 'Mặc định', note: 'Nền trắng xanh nguyên bản, không ảnh nền.', previewUrl: '', previewBg: '' },
    { key: 'trung_thu', label: 'Trung Thu', note: 'Ảnh nền trăng rằm làm chìm, tông tím sen.', previewUrl: '', previewBg: 'linear-gradient(135deg, rebeccapurple, gold)' },
    { key: 'meo_than_tai', label: 'Mèo Thần Tài', note: 'Tông đỏ vàng may mắn.', previewUrl: '', previewBg: 'linear-gradient(135deg, firebrick, goldenrod)' },
  ],
}
let settings: StoreSettings = { ...SETTINGS_DEFAULT }
let themes: ShopThemeList = { ...THEMES_DEFAULT }

/** Chỉ cho test: về dữ liệu giả ban đầu. */
export function resetWpBackoffice() {
  settings = { ...SETTINGS_DEFAULT }
  themes = { ...THEMES_DEFAULT }
}

const TRAINING: TrainingList = {
  items: [
    {
      id: 1, title: 'Bán hàng tại quầy', type: 'Máy bán', tabs: [
        {
          title: 'Thao tác cơ bản', lessons: [
            { title: 'Tạo hoá đơn và thanh toán', youtubeId: '', description: 'Quét mã vạch hoặc tìm tên hàng, chọn khách, bấm Thanh toán.', faqs: [{ question: 'Khách đổi ý bỏ một món?', answer: 'Bấm biểu tượng thùng rác ở dòng hàng.' }], resources: [{ title: 'Hướng dẫn in bill', type: 'PDF', url: 'https://example.com/huong-dan.pdf' }] },
          ],
        },
      ],
    },
    { id: 2, title: 'Trả hàng, đổi hàng', type: 'Máy bán', tabs: [] },
  ],
}

export const corePolicyHandlers = [
  http.get(apiUrl('/policies', CORE_BASE), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    const q = new URL(request.url).searchParams
    const at = q.get('at') ?? localBusinessDate()
    const branch = q.get('branch')
    const items = FAKE_POLICIES.filter((p) => !branch || !p.scope.branchCodes?.length || p.scope.branchCodes.includes(branch))
    return ok<CorePolicyList>({ asOf: at, etag: `fake-${items.length}`, items })
  }),
  // [2026-12-03 Võ Hoàng] Sổ đăng ký (tên + mô tả chương trình ở lý do phát hành, BH18 nối "tên — mô tả") (đóng góp)
  http.get(apiUrl('/policy-registry', CORE_BASE), async ({ request }) => {
    const blocked = await guard(request)
    if (blocked) return blocked
    return ok({ items: FAKE_POLICIES.map((p) => ({ policyId: p.policyId, policyKey: p.policyKey, versions: [{ version: p.version, reason: FAKE_REASONS[p.policyKey] ?? null }] })) })
  }),
]

export const wpBackofficeHandlers = [
  // [2026-12-07 05:30 PM Võ Hoàng] Phiếu BH10 Bán lẻ kế toán lập của shop (TGS_POS_Ketoan_Orders_Rest) — một phiếu mẫu ngày đầu khoảng lọc (đóng góp)
  http.get(wpRestUrl('/ketoan-orders'), ({ request }) => {
    const from = new URL(request.url).searchParams.get('from') || localBusinessDate()
    const row: WpKetoanOrder = {
      id: 'kt:fake-bh10-1', docId: 'fake-bh10-1', code: 'BH2612000001', businessDate: from, createdAt: `${from}T08:30:00+07:00`,
      customer: { name: 'Khách kế toán', phone: '0900000010' },
      lines: [{ lineId: 'kt1', productId: '1', sku: 'SUA-001', name: 'Sữa (phiếu kế toán)', unitName: 'Hộp', unitQty: 1, unitRatio: 1, unitPrice: 108000, taxRate: 8, amount: 100000, taxAmount: 8000, isGift: false }],
      subtotal: 100000, taxTotal: 8000, total: 108000, paid: 108000, payments: [{ method: 'cash', label: 'Tiền mặt', amount: 108000 }],
      note: '', source: 'ke-toan', sourceName: 'Kế toán',
    }
    return HttpResponse.json([row])
  }),
  http.get(wpRestUrl('/cskh'), ({ request }) => {
    const q = new URL(request.url).searchParams
    const from = q.get('from') || localBusinessDate()
    const to = q.get('to') || from
    return HttpResponse.json<CskhReport>({ from, to, rows: cskhRows(to) })
  }),
  http.get(wpRestUrl('/activity-log'), ({ request }) => {
    const q = new URL(request.url).searchParams
    const to = q.get('to') || localBusinessDate()
    return HttpResponse.json(activityLog(q.get('from') || to, to, q.get('act') ?? ''))
  }),
  http.get(wpRestUrl('/settings'), () => HttpResponse.json(settings)),
  http.post(wpRestUrl('/settings'), async ({ request }) => {
    const b = ((await request.json().catch(() => null)) ?? {}) as Partial<StoreSettings>
    if ((b.storeName ?? '').length > 200) return HttpResponse.json({ code: 'invalid', message: 'Thông tin cửa hàng dài quá.', data: { status: 422 } }, { status: 422 })
    settings = { ...settings, ...Object.fromEntries(Object.entries(b).filter(([k]) => k !== 'siteName' && k in settings)) }
    return HttpResponse.json(settings)
  }),
  http.get(wpRestUrl('/shop-theme'), () => HttpResponse.json(themes)),
  http.post(wpRestUrl('/shop-theme'), async ({ request }) => {
    const b = ((await request.json().catch(() => null)) ?? {}) as { theme?: string }
    const found = themes.themes.find((t) => t.key === b.theme)
    themes = { ...themes, saved: found ? found.key : themes.defaultKey }
    return HttpResponse.json({ ...themes, label: (found ?? themes.themes[0])?.label ?? '' })
  }),
  http.get(wpRestUrl('/training'), () => HttpResponse.json(TRAINING)),
]
