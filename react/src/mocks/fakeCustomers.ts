import type { Customer } from '@/api/types'

// Khách giả cho fake API (docs 13 §4): tên Việt ngẫu nhiên, SĐT ngẫu nhiên, sinh có seed nên lần nào cũng như nhau.
// KHÔNG lấy từ local_ledger_person / wp_users.

const HO = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý']
const DEM = ['Thị', 'Văn', 'Minh', 'Thu', 'Ngọc', 'Hữu', 'Thanh', 'Quốc', 'Kim', 'Bảo', 'Gia', 'Anh']
const TEN = ['An', 'Bình', 'Chi', 'Dũng', 'Giang', 'Hà', 'Hải', 'Hạnh', 'Hoa', 'Hùng', 'Hương', 'Khánh', 'Lan', 'Linh', 'Long', 'Mai', 'Nam', 'Nga', 'Ngân', 'Phúc', 'Phương', 'Quân', 'Tâm', 'Thảo', 'Trang', 'Tú', 'Vy', 'Yến']
const PHO = ['Lê Lợi', 'Trần Hưng Đạo', 'Nguyễn Trãi', 'Hai Bà Trưng', 'Quang Trung', 'Lý Thường Kiệt', 'Phan Chu Trinh']
const QUAN = ['Quận 1', 'Quận 3', 'Gò Vấp', 'Bình Thạnh', 'Thủ Đức', 'Tân Bình']

function mulberry32(seed: number) {
  return () => {
    seed |= 0
    seed = (seed + 0x6d2b79f5) | 0
    let t = Math.imul(seed ^ (seed >>> 15), 1 | seed)
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

export function fakeCustomers(count = 300): Customer[] {
  const rand = mulberry32(20261030)
  const pick = <T>(xs: T[]) => xs[Math.floor(rand() * xs.length)]!
  const phones = new Set<string>()
  const out: Customer[] = []
  for (let i = 1; out.length < count; i++) {
    const phone = `09${String(Math.floor(rand() * 1e8)).padStart(8, '0')}`
    if (phones.has(phone)) continue
    phones.add(phone)
    const company = i % 25 === 0
    out.push({
      id: `kh-${String(i).padStart(4, '0')}`,
      name: company ? `Công ty TNHH ${pick(TEN)} ${pick(TEN)} (giả)` : `${pick(HO)} ${pick(DEM)} ${pick(TEN)}`,
      phone,
      address: `${1 + Math.floor(rand() * 300)} ${pick(PHO)}, ${pick(QUAN)}`,
      taxCode: company ? `03${String(Math.floor(rand() * 1e8)).padStart(8, '0')}` : '',
      email: '',
      orderCount: Math.floor(rand() * 40),
      lastOrderAt: null,
      // Ngày sinh / hạng (Q17: kế toán giữ) suy từ số thứ tự, không gọi rand() để dãy khách cũ giữ nguyên.
      birthday: `${1980 + (i % 30)}-${String(((i * 7) % 12) + 1).padStart(2, '0')}-${String(((i * 13) % 28) + 1).padStart(2, '0')}`,
      memberLevel: i % 10 === 0 ? 'gold' : i % 7 === 0 ? 'silver' : null,
    })
  }
  return out
}
