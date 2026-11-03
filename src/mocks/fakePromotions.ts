import type { PromotionPolicy } from '@/api/types'

// 🧪 Chương trình khuyến mãi MẪU cho fake API (định dạng đúng bảng wp_global_selling_policy). Phủ các loại hay dùng,
// trên mã có thật trong fixture. Chương trình thật: người dùng khai ở tgs_selling_policy rồi API thật trả về.
// Chương trình TỰ ÁP (đổi giá) đặt trên mã KHÔNG dùng trong e2e cũ, để tổng tiền các bài cũ không đổi theo ngày chạy.
// Bộ đối chiếu engine với PHP dùng bộ mẫu riêng (scripts/doi-chieu-khuyen-mai) phủ cả ca biên.

const FROM = 1577836800 // 2020-01-01
const TO = 4070908800 // 2099-01-01

const base = { status: 1, isDeleted: false, autoApply: true, startDate: FROM, endDate: TO, applyToBlogIds: [], applyToBatchIds: [], productSkus: [] }

export const FAKE_PROMOTIONS_VERSION = 'fake-km-1'

export const FAKE_PROMOTIONS: PromotionPolicy[] = [
  {
    ...base,
    id: 101,
    title: 'Blevit Rice & Corn còn 110.000 khi mua từ 2 hộp',
    code: 'BLEVIT110',
    type: 1,
    priority: 1,
    rules: [{ type: 'fixed_price', sku: '100033020', price: 110000, min_qty: 2 }],
    meta: {},
  },
  {
    ...base,
    id: 102,
    title: 'XXDD ly rong biển giảm theo số lượng (trần 800đ mỗi ly)',
    code: 'XXDDSL',
    type: 5,
    priority: 1,
    rules: [
      { type: 'percent_discount', sku: '160219003', discount_percent: 5, min_qty: 1, max_discount: 800, max_discount_mode: 'unit' },
      { type: 'percent_discount', sku: '160219003', discount_percent: 10, min_qty: 3, max_discount: 800, max_discount_mode: 'unit' },
    ],
    meta: {},
  },
  {
    ...base,
    id: 103,
    title: 'Mua 2 Biomil 400g hoặc 1 Biomil 800g tặng 1 hộp Me n Mil',
    code: 'BIOMILQUA',
    type: 2,
    priority: 2,
    rules: [{ type: 'buy_x_get_y', buy_items: [{ sku: '100021001', qty: 2 }, { sku: '100021002', qty: 1 }], gift_options: [{ sku: '100045001Z', qty: 1 }] }],
    meta: { stacking: { allow_with_other_policies: true } },
  },
  {
    ...base,
    id: 104,
    title: 'Mua 1 lốc Dielac 110ml chọn 1 trong 2 quà',
    code: 'DIELACLOC',
    type: 2,
    priority: 2,
    rules: [
      {
        type: 'buy_x_get_y',
        buy_items: [{ sku: '120052009', qty: 1, unit_name: 'Lốc_4' }],
        gift_options: [
          { sku: '100045001Z', qty: 1 },
          { sku: '110123010Z', qty: 1 },
        ],
      },
    ],
    meta: { stacking: { allow_with_other_policies: true } },
  },
  {
    ...base,
    id: 105,
    title: 'Đơn từ 1.000.000đ tặng Hipp 3 Organic',
    code: 'DON1TR',
    type: 14,
    priority: 3,
    rules: [{ type: 'order_total_gift', gift_options: [{ sku: '110123010Z', qty: 1 }] }],
    // Kho quà chung mặc định của loại 14 ('order_total_gift'): quà của chương trình khác cùng đơn chia chung quyền lợi.
    meta: { conditions: { min_order_total: 1000000 }, stacking: { allow_with_other_policies: true } },
  },
  {
    ...base,
    id: 106,
    title: 'Mua đủ 3 hộp sữa nhỏ tặng hộp rẻ nhất',
    code: 'SUANHO3',
    type: 15,
    priority: 3,
    rules: [{ type: 'buy_any_lowest_gift', required_quantity: 3, gift_quantity: 1, eligible_skus: ['120052009', '120052010', '211132001'] }],
    meta: { stacking: { allow_with_other_policies: true } },
  },
  {
    ...base,
    id: 107,
    title: 'Voucher 5% tối đa 30.000đ cho đơn từ 200.000đ',
    code: 'VC5',
    type: 10,
    priority: 4,
    autoApply: false,
    rules: [{ type: 'voucher', discount_type: 'percent', discount_value: 5, max_discount: 30000, min_order_amount: 200000 }],
    meta: {},
  },
  {
    ...base,
    id: 108,
    title: 'Sinh nhật trong tháng: Me n Mil 1L giảm 8%',
    code: 'SINHNHAT',
    type: 5,
    priority: 1,
    rules: [{ type: 'percent_discount', sku: '100045002', discount_percent: 8 }],
    meta: { customer_scope: { birthday_mode: 'month' } },
  },
  {
    ...base,
    id: 109,
    title: 'Mua 2 Kun 110ml tặng Hipp số 2 (quà đã hết)',
    code: 'KUNHET',
    type: 2,
    priority: 4,
    rules: [{ type: 'buy_x_get_y', buy_items: [{ sku: '130211038', qty: 2 }], gift_options: [{ sku: '110123009Z', qty: 1 }] }],
    meta: {},
  },
  {
    ...base,
    id: 110,
    title: 'Chỉ thứ 7 – Chủ nhật: Blevit Fruits giảm 2%',
    code: 'CUOITUAN',
    type: 5,
    priority: 1,
    rules: [{ type: 'percent_discount', sku: '100033021', discount_percent: 2 }],
    meta: { schedule: { weekdays_enabled: 1, weekdays: [6, 7] } },
  },
  {
    ...base,
    id: 111,
    title: 'Mã KM giảm 10.000đ, cả hệ thống chỉ 1 lượt',
    code: 'TGS1LUOT',
    type: 10,
    priority: 4,
    autoApply: false,
    // Giới hạn lượt kiểm ở cả máy (lúc áp mã) lẫn server (lúc lưu đơn); fake ghi lượt khi lưu (db.promoUsage).
    rules: [{ type: 'voucher', discount_type: 'fixed', discount_value: 10000, min_order_amount: 0, total_qty: 1, per_customer: 0 }],
    meta: {},
  },
]
