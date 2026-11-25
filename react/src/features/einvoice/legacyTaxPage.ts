// [2026-11-25 Võ Hoàng] Mở trang cũ "Kiểm tra gửi thuế" thành tab của máy bán cho các thao tác chưa làm lại trên React (đóng góp)
import { BOOT } from '@/app/boot'
import { openTab, pageTabs } from '@/features/sale/legacy/pageTabs'

/** Trang cũ mở trong tab của máy bán (?compact_embed=1: vỏ WP không chuyển sang màn React). */
export function legacyTaxPageUrl(basename = BOOT?.basename ?? '/pos'): string {
  return `${basename.replace(/\/pos\/?$/, '')}/pos-viettel-tax/?compact_embed=1`
}

/** Mở bằng URL (không qua bảng slug → React, vì slug này đã có màn React). */
export function openLegacyTaxPage() {
  pageTabs.set(openTab(pageTabs.get(), 'Kiểm tra gửi thuế (màn cũ)', { url: legacyTaxPageUrl() }))
}
