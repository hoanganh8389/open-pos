// Đối chiếu engine điểm TS với engine PHP (tgs_loyalty_points). Sinh dữ liệu mẫu (có seed): hạng, cài đặt, ~16 chính
// sách phủ 6 loại + ca biên, 400 đơn ngẫu nhiên (khách có / không hồ sơ, các hạng, số dư điểm).
//   node scripts/doi-chieu-diem/gen-cases.mjs
//   php -d extension=mbstring scripts/doi-chieu-diem/run-php.php > scripts/doi-chieu-diem/php-results.json
import fs from 'node:fs'

let seed = 5112026
const rand = () => ((seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648)
const pick = (a) => a[Math.floor(rand() * a.length)]
const int = (lo, hi) => lo + Math.floor(rand() * (hi - lo + 1))

const tiers = [
  { key: 'member', name: 'Thành viên', minPoints: 0, multiplier: 1, color: '#90A4AE' },
  { key: 'silver', name: 'Bạc', minPoints: 1000, multiplier: 1.2, color: '#5C6BC0' },
  { key: 'gold', name: 'Vàng', minPoints: 5000, multiplier: 1.5, color: '#F9A825' },
  { key: 'vip', name: 'VIP', minPoints: 20000, multiplier: 2, color: '#696cff' },
]
const settings = { enablePosEarn: true, enablePosRedeem: true, enableTierMultiplier: true, minRedeemPoints: 0, pointLabel: 'điểm' }

const FAR_PAST = 1577836800
const FAR_FUTURE = 2145916800 // 2038-01-01 (vừa PHP 32 bit của LocalWP)
let id = 0
const P = (type, title, rules, extra = {}) => ({
  id: ++id,
  code: extra.code ?? `LP_${String(id).padStart(2, '0')}`,
  title,
  type,
  priority: extra.priority ?? id % 3,
  status: extra.status ?? 1,
  isDeleted: false,
  autoApply: extra.autoApply ?? true,
  startDate: extra.startDate ?? 0,
  endDate: extra.endDate ?? 0,
  applyToBlogIds: extra.blogs ?? [],
  rules,
})

const policies = [
  P(1, '1 điểm / 10.000đ', { earn_rate: 1, earn_unit: 10000, point_expiry_days: 365 }),
  P(1, '2 điểm / 50.000đ, tối đa 30 điểm, đơn từ 100.000đ', { earn_rate: 2, earn_unit: 50000, max_points_per_order: 30, min_order_amount: 100000 }),
  P(1, 'Đơn vị 0 (bị bỏ)', { earn_rate: 1, earn_unit: 0 }),
  P(2, 'Điểm theo mã', { rules: [{ sku: '100021001', points: 5 }, { sku: '160219002', points: 1.5 }, { sku: '', points: 9 }, { sku: '120052009', points: 0 }] }),
  P(3, 'Nhân x3 cuối tuần (cấu hình)', { earn_rate: 1, earn_unit: 20000, rules: { multiplier: 3 } }),
  P(3, 'Nhân mặc định x2', { earn_rate: 1, earn_unit: 100000 }),
  P(4, 'Thưởng theo mốc', { rules: [{ min_amount: 300000, bonus_points: 10 }, { min_amount: 1000000, bonus_points: 50 }, { min_amount: 2000000, bonus_points: 0 }] }),
  P(1, 'Chỉ shop 3', { earn_rate: 5, earn_unit: 10000 }, { blogs: [3] }),
  P(1, 'Chưa tới ngày', { earn_rate: 5, earn_unit: 10000 }, { startDate: FAR_FUTURE }),
  P(1, 'Đã hết hạn', { earn_rate: 5, earn_unit: 10000 }, { endDate: FAR_PAST }),
  P(1, 'Tạm dừng', { earn_rate: 5, earn_unit: 10000 }, { status: 0 }),
  P(1, 'Không tự áp', { earn_rate: 5, earn_unit: 10000 }, { autoApply: false }),
  P(5, 'Đổi quà', {
    min_order_amount: 0,
    rules: {
      rewards: [
        { reward_code: 'BINH', sku: 'GIFT01', name: 'Bình nước', points_required: 200, quantity: 1 },
        { reward_code: 'GAU', sku: 'GIFT02', name: 'Gấu bông', points_required: 500, tier_costs: { gold: 400, vip: 300 }, min_tier: 'silver' },
        { sku: 'GIFT03', name: '', points_required: 50, is_tracking: 1 },
        { reward_code: 'TAT', sku: 'X', name: 'Đã tắt', points_required: 10, status: 0 },
        { reward_code: 'CHUA', sku: 'Y', name: 'Chưa tới ngày', points_required: 10, start_at: '2037-12-01 00:00' },
        { reward_code: 'HET', sku: 'Z', name: 'Đã hết', points_required: 10, end_at: '2020-01-01' },
        { reward_code: 'KHONG', sku: 'W', name: 'Điểm 0', points_required: 0 },
      ],
    },
  }),
  P(6, 'Đổi voucher', {
    min_order_amount: 200000,
    rules: { rewards: [{ reward_code: 'VC50', name: 'Voucher 50.000đ', points_required: 1000, discount_type: 'fixed', discount_value: 50000, expires_in_days: 30, min_tier: 'gold' }, { name: 'Voucher 10%', points_required: 800, discount_type: 'percent', discount_value: 10, max_discount: 100000, voucher_prefix: 'TGS10-' }] },
  }),
]

const SKUS = ['100021001', '100021002', '120052009', '160219002', '190422021']
const NOW_WALL = 1793611800 // 2026-11-02 10:30 giờ shop, đọc như UTC
const cases = []
for (let i = 1; i <= 400; i++) {
  const items = Array.from({ length: int(1, 4) }, () => ({ sku: pick(SKUS), qty: int(1, 12) }))
  const orderTotal = pick([0, 9999, 10000, 55000, 99999, 100000, 250000, 300000, 999999, 1000000, 1234567, 2500000, int(1, 3000000)])
  const hasCustomer = rand() < 0.75
  cases.push({
    id: i,
    storeId: rand() < 0.1 ? 3 : 2,
    orderTotal,
    items,
    tierKey: hasCustomer ? pick(['member', 'silver', 'gold', 'vip', '', 'khong-co']) : null,
    points: hasCustomer ? pick([0, 100, 199, 200, 450, 800, 1000, 5000]) : 0,
    enableTierMultiplier: rand() < 0.8,
  })
}

fs.writeFileSync(new URL('./cases.json', import.meta.url), JSON.stringify({ nowWall: NOW_WALL, tiers, settings, policies, cases }))
console.log(`${policies.length} chính sách, ${cases.length} đơn`)
