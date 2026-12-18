import type { HeaderMenuItem, PosHeaderData } from '@/infrastructure/posHeader'

// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: kế toán phát hành hoá đơn (công tắc BH17) → menu đầu trang (pos-sidebar.php)
// bỏ mục "Kiểm tra gửi thuế" (khoá viettel_tax / trang pos-viettel-tax); khối, nhóm rỗng sau khi bỏ cũng ẩn. (đóng góp)
const isTaxItem = (i: HeaderMenuItem) => i.key === 'viettel_tax' || /pos-viettel-tax/.test(i.url)

export function withoutTaxMenu(d: PosHeaderData): PosHeaderData {
  const groups = d.groups
    .map((g) => ({ ...g, sections: g.sections.map((s) => ({ ...s, items: s.items.filter((i) => !isTaxItem(i)) })).filter((s) => s.items.length > 0) }))
    .filter((g) => g.sections.length > 0)
  return { ...d, groups, promoted: d.promoted.filter((i) => !isTaxItem(i)) }
}
