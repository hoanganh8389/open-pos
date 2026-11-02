// Đối chiếu engine khuyến mãi TS với engine PHP (tgs_selling_policy). Sinh dữ liệu mẫu (có seed):
// sản phẩm + ĐVT + lô + khách + ~35 chương trình phủ mọi loại / mọi định dạng luật + 400 giỏ.
//   node scripts/doi-chieu-khuyen-mai/gen-cases.mjs
//   php scripts/doi-chieu-khuyen-mai/run-php.php > scripts/doi-chieu-khuyen-mai/php-results.json
// Các chương trình ở đây cũng là chương trình mẫu của fake API; chương trình thật người dùng thêm tay sau.
import fs from 'node:fs'

let seed = 11022026
const rand = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648)
const pick = (a) => a[Math.floor(rand() * a.length)]
const int = (lo, hi) => lo + Math.floor(rand() * (hi - lo + 1))

// Sản phẩm: id, sku, tên, giá ĐVT gốc, mã cha (HSD con), theo lô, tồn.
const products = [
  { id: 101, sku: '100021001', name: 'Biomil Plus 1 400g', price: 325000, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 93 },
  { id: 102, sku: '100021002', name: 'Biomil Plus 1 800g', price: 650000, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 5 },
  { id: 103, sku: '120052009', name: 'Sữa VNM Dielac Grow 110ml', price: 8750, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 71 },
  { id: 104, sku: '120052010', name: 'Sữa VNM Dielac Grow 180ml', price: 13875, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 49 },
  { id: 105, sku: '160219002', name: 'Kun XX', price: 14000, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 89 },
  { id: 106, sku: '211132001', name: 'Sữa chua Phố Lu', price: 7000, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 33 },
  { id: 107, sku: '211132001A', name: 'Sữa chua Phố Lu (HSD 2027)', price: 7000, parentSku: '211132001', isTracking: false, hasHsdChildren: false, stockQty: 20 },
  { id: 108, sku: '130211038', name: 'Bánh ăn dặm', price: 5250, parentSku: '', isTracking: true, hasHsdChildren: false, stockQty: 40 },
  { id: 109, sku: 'GIFT01', name: 'Bình nước quà tặng', price: 0, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 12 },
  { id: 110, sku: 'GIFT02', name: 'Gấu bông quà tặng', price: 0, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 0 },
  { id: 111, sku: 'GIFT03', name: 'Yếm ăn quà tặng', price: 0, parentSku: '', isTracking: true, hasHsdChildren: false, stockQty: 30 },
  { id: 112, sku: '190422021', name: 'Khăn ướt', price: 22000, parentSku: '', isTracking: false, hasHsdChildren: false, stockQty: 60 },
]
// ĐVT theo bảng giá, đúng thứ tự bảng giá trả: ĐVT chính trước, rồi tỉ lệ tăng dần.
const units = {
  120052009: [
    { unit: 'Lốc_4', ratio: 4, isDefault: true, unitPrice: 35000, hasPrice: true },
    { unit: 'Hộp', ratio: 1, isDefault: false, unitPrice: 8750, hasPrice: true },
    { unit: 'Thùng_48', ratio: 48, isDefault: false, unitPrice: 407000, hasPrice: true },
  ],
  120052010: [
    { unit: 'Hộp', ratio: 1, isDefault: false, unitPrice: 13875, hasPrice: true },
    { unit: 'Lốc_4', ratio: 4, isDefault: false, unitPrice: 55500, hasPrice: true },
  ],
  211132001: [
    { unit: 'Vỉ_4', ratio: 4, isDefault: true, unitPrice: 28000, hasPrice: true },
    { unit: 'Hộp', ratio: 1, isDefault: false, unitPrice: 7000, hasPrice: true },
  ],
  GIFT01: [{ unit: 'Cái', ratio: 1, isDefault: true, unitPrice: 0, hasPrice: true }],
}
const lots = { 'LOT-A1': 1, 'LOT-A2': 1, 'LOT-B1': 2, 'LOT-C1': 3 }
const lotHsd = { 'LOT-A1': '2027-03-01', 'LOT-A2': '2026-12-15', 'LOT-B1': '2027-03-20', 'LOT-C1': '2028-01-01' }
const hcl = { 7: ['120052009', '120052010', '160219002'] }
const customers = [
  { id: 501, birthday: '1990-11-20', memberLevel: 'gold' },
  { id: 502, birthday: '1985-02-02', memberLevel: 'silver' },
  { id: 503, birthday: '2000-11-02', memberLevel: null },
  { id: 504, birthday: '1999-11-05', memberLevel: null },
]

const FAR_PAST = 1577836800 // 2020-01-01
const FAR_FUTURE = 4070908800 // 2099-01-01
let pid = 0
const P = (type, title, rules, extra = {}) => ({
  id: ++pid,
  title,
  code: extra.code ?? `TGS_DEMO_${String(pid).padStart(2, '0')}`,
  type,
  priority: extra.priority ?? pid % 4,
  status: extra.status ?? 1,
  isDeleted: false,
  autoApply: extra.autoApply ?? true,
  startDate: extra.startDate === undefined ? FAR_PAST : extra.startDate,
  endDate: extra.endDate === undefined ? FAR_FUTURE : extra.endDate,
  applyToBlogIds: extra.blogs ?? [],
  applyToBatchIds: extra.batches ?? [],
  productSkus: extra.productSkus ?? [],
  rules,
  meta: extra.meta ?? {},
})

const policies = [
  P(1, 'Biomil 400g còn 299.000 khi mua từ 2 lon', [{ type: 'fixed_price', sku: '100021001', price: 299000, min_qty: 2 }]),
  P(1, 'Dielac 110ml lốc 4 còn 32.000', [{ type: 'fixed_price', sku: '120052009', price: 32000, unit_name: 'Lốc_4' }]),
  P(1, 'Giá cố định theo ĐVT không còn trong bảng giá (bị bỏ)', [{ type: 'fixed_price', sku: '120052009', price: 30000, unit_name: 'Két' }]),
  P(2, 'Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng bình nước', [
    { type: 'buy_x_get_y', buy_items: [{ sku: '100021001', qty: 2 }, { sku: '100021002', qty: 1 }], gift_options: [{ sku: 'GIFT01', qty: 1 }] },
  ]),
  P(2, 'Mua 4 Phố Lu HSD 2027 (khai trùng mã) chọn quà', [
    {
      type: 'buy_x_get_y',
      buy_items: [{ sku: '211132001', qty: 4, hsd_filter: { mode: 'year', year: 2027 } }, { sku: '211132001', qty: 4 }],
      gift_options: [{ sku: 'GIFT01', qty: 1 }, { sku: 'GIFT03', qty: 2 }],
    },
  ]),
  P(2, 'Mua 3 hộp sữa nhỏ (một trong hai mã) tặng gấu', [{ type: 'buy_x_get_y', buy_skus: ['120052009', '120052010'], buy_qty: 3, gift_options: [{ sku: 'GIFT02', qty: 1 }] }]),
  P(2, 'Định dạng cũ: mua 2 Kun tặng 1 Kun', [{ type: 'buy_x_get_y', buy: { sku: '160219002', qty: 2 }, get: { sku: '160219002', qty: 1 } }]),
  P(2, 'Mua 1 lốc Dielac tặng 1 hộp (dùng chung kho quà)', [
    { type: 'buy_x_get_y', buy_items: [{ sku: '120052009', qty: 1, unit_name: 'Lốc_4' }], gift_options: [{ sku: '120052009', qty: 1, unit_name: 'Hộp' }] },
  ], { meta: { gift_combination: { mode: 'shared', pool_key: 'qua_sua_nho' }, stacking: { allow_with_other_policies: true } } }),
  P(4, 'Lô 1 giá 300.000', [{ type: 'batch_price', batch_ids: [1], price: 300000 }]),
  P(5, 'Khăn ướt giảm 10% tối đa 50.000', [{ type: 'percent_discount', sku: '190422021', discount_percent: 10, max_discount: 50000 }]),
  P(5, 'Kun giảm theo SL, trần mỗi hộp 2.000', [
    { type: 'percent_discount', sku: '160219002', discount_percent: 5, min_qty: 1, max_discount: 2000, max_discount_mode: 'unit' },
    { type: 'percent_discount', sku: '160219002', discount_percent: 10, min_qty: 3, max_discount: 2000, max_discount_mode: 'unit' },
  ]),
  P(5, 'Phố Lu giảm 5.000 mỗi vỉ', [{ type: 'percent_discount', sku: '211132001', fixed_discount_amount: 5000, unit_name: 'Vỉ_4', min_qty: 1 }]),
  P(7, 'VIP vàng giảm 3% (chỉ qua mã)', [{ type: 'loyalty', member_level: 'gold', discount_percent: 3, max_discount: 100000 }], { code: 'VIPGOLD' }),
  P(10, 'Voucher 5% tối đa 30.000, đơn từ 200.000', [{ type: 'voucher', discount_type: 'percent', discount_value: 5, max_discount: 30000, min_order_amount: 200000 }], { code: 'VC5', autoApply: false }),
  P(10, 'Voucher 20.000 đã hết lượt', [{ type: 'voucher', discount_type: 'fixed', discount_value: 20000, total_qty: 10 }], { code: 'VCHET', meta: { total_used: 10 } }),
  P(13, 'Combo sữa nhỏ', [
    { type: 'pool_combo_discount', pool_skus: ['120052009', '120052010', '160219002'], qty_tiers: [{ min_qty: 4, pct: 3 }, { min_qty: 8, pct: 5 }], combo_rule: { min_distinct_skus: 2, pct: 7 } },
  ]),
  P(14, 'Đơn từ 500.000 tặng bình nước', [{ type: 'order_total_gift', gift_options: [{ sku: 'GIFT01', qty: 1 }] }], { meta: { conditions: { min_order_total: 500000 } } }),
  P(14, 'Đơn từ 1.000.000 chọn quà', [{ type: 'order_total_gift', gift_options: [{ sku: 'GIFT01', qty: 1 }, { sku: 'GIFT03', qty: 2 }] }], {
    meta: { conditions: { min_order_total: 1000000 }, gift_combination: { mode: 'shared', pool_key: 'qua_don' } },
  }),
  P(15, 'Mua đủ 3 sữa nhỏ tặng hộp rẻ nhất', [{ type: 'buy_any_lowest_gift', required_quantity: 3, gift_quantity: 1, eligible_skus: ['120052009', { sku: '120052010' }, '160219002'] }], {
    meta: { gift_combination: { mode: 'shared', pool_key: 'qua_sua_nho' } },
  }),
  P(12, 'Tuỳ chỉnh: giá cố định + giảm %', [{ type: 'fixed_price', sku: '100021002', price: 620000 }, { type: 'percent_discount', sku: '190422021', discount_percent: 15 }]),
  P(5, 'Chỉ thứ 7 – Chủ nhật', [{ type: 'percent_discount', sku: '100021001', discount_percent: 2 }], { meta: { schedule: { weekdays_enabled: 1, weekdays: [6, 7] } } }),
  P(5, 'Khung giờ qua đêm 22:00 – 11:00', [{ type: 'percent_discount', sku: '100021001', discount_percent: 1 }], {
    meta: { schedule: { time_range_enabled: true, time_start: '22:00', time_end: '11:00' } },
  }),
  P(5, 'Sinh nhật trong tháng giảm 8%', [{ type: 'percent_discount', sku: '100021001', discount_percent: 8 }], { meta: { customer_scope: { birthday_mode: 'month' } } }),
  P(5, 'Sinh nhật đúng ngày', [{ type: 'percent_discount', sku: '100021002', discount_percent: 8 }], { meta: { customer_scope: { birthday_mode: 'day' } } }),
  P(5, 'Sinh nhật trong tuần', [{ type: 'percent_discount', sku: '190422021', discount_percent: 4 }], { meta: { customer_scope: { birthday_mode: 'week' } } }),
  P(5, 'Chỉ shop 3', [{ type: 'percent_discount', sku: '100021001', discount_percent: 6 }], { blogs: [3] }),
  P(5, 'Giới hạn SKU không có trong giỏ', [{ type: 'percent_discount', sku: '100021001', discount_percent: 6 }], { productSkus: ['999999'] }),
  P(5, 'Nhóm hàng sữa nhỏ (HCL 7)', [{ type: 'percent_discount', sku: '120052010', discount_percent: 3 }], { meta: { scope: { mode: 'hcl_group', hcl_id: 7 } } }),
  P(5, 'Chỉ mã đã chọn (khoá)', [{ type: 'percent_discount', sku: '190422021', discount_percent: 3 }], { meta: { scope: { selected_skus: ['190422021'], lock_to_selected_skus: 1 } } }),
  P(1, 'Đơn từ 300.000 mới áp', [{ type: 'fixed_price', sku: '160219002', price: 12000 }], { meta: { conditions: { min_order_total: 300000 } } }),
  P(1, 'Chỉ đơn sỉ', [{ type: 'fixed_price', sku: '160219002', price: 11000 }], { meta: { conditions: { order_types: { wholesale: 1 } } } }),
  P(1, 'Không tự áp (nhập mã)', [{ type: 'fixed_price', sku: '100021001', price: 1000 }], { autoApply: false, code: 'TAYONLY' }),
  P(1, 'Đã hết hạn', [{ type: 'fixed_price', sku: '100021001', price: 1000 }], { endDate: 1609459200 }),
  P(1, 'Tạm dừng', [{ type: 'fixed_price', sku: '100021001', price: 1000 }], { status: 0 }),
  P(2, 'Lô 2: mua 1 bánh tặng 1 bình', [{ type: 'buy_x_get_y', buy_items: [{ sku: '130211038', qty: 1 }], gift_options: [{ sku: 'GIFT01', qty: 1 }] }], { batches: [2] }),
]

// Giỏ ngẫu nhiên. Giờ của shop cố định: thứ Hai 02/11/2026 10:30.
const NOW = { weekday: 1, time: '10:30', date: '2026-11-02', unix: 1793586600 }
const cases = []
for (let i = 1; i <= 400; i++) {
  const n = int(1, 5)
  const items = []
  for (let k = 0; k < n; k++) {
    const p = pick(products.filter((x) => x.price > 0))
    const cfgs = units[p.sku]
    const u = cfgs && rand() < 0.7 ? pick(cfgs) : { unit: cfgs ? 'Hộp' : 'Cái', ratio: 1, unitPrice: p.price }
    const saleQty = int(1, rand() < 0.2 ? 12 : 4)
    const item = { key: `l${i}-${k}`, productId: p.id, sku: p.sku, name: p.name, price: u.unitPrice || p.price, saleQty, unitName: u.unit, unitRatio: u.ratio }
    if (p.isTracking || p.sku.startsWith('211132001')) {
      const pool = Object.keys(lots)
      const codes = Array.from({ length: saleQty * u.ratio }, () => pick(pool))
      item.lotBarcodes = codes
      item.lotDetails = codes.map((c) => ({ barcode: c, expDate: lotHsd[c] }))
    } else if (rand() < 0.2) {
      item.hsd = pick(['2027-05-01', '2026-12-01', '03/2027'])
    }
    if (rand() < 0.05) item.isGiftShadow = true
    items.push(item)
  }
  const cartTotal = items.reduce((t, it) => t + it.price * it.saleQty, 0)
  const customer = rand() < 0.4 ? pick(customers) : undefined
  const coupon = rand() < 0.25 ? pick(['VC5', 'VCHET', 'VIPGOLD', 'TAYONLY', 'KHONGCO', 'TGS_DEMO_02']) : undefined
  cases.push({ id: i, storeId: rand() < 0.1 ? 3 : 2, orderType: pick(['', 'retail', 'retail', 'so']), customer, items, cartTotal, coupon })
}

const data = { now: NOW, products, units, lots, hcl, customers, policies, cases }
fs.writeFileSync(new URL('./cases.json', import.meta.url), JSON.stringify(data))
console.log(`${policies.length} chương trình, ${cases.length} giỏ`)
