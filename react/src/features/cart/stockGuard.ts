import { findSaleUnit, preferredSaleUnit } from '@tgs/pos-core'
import type { CartProduct, CartState } from './cartLogic'

// Chặn thêm vượt tồn NGAY lúc quét / chọn (POS cũ GIA_VA_DON_VI_TINH.md §10.10): tính thuần trên máy, tồn trừ số đã
// nằm trong MỌI hoá đơn đang mở. Không biết tồn (mất mạng, chưa tải) thì cho thêm — cổng kiểm giỏ lúc thanh toán và
// server vẫn kiểm lại. Tồn theo đơn vị nhỏ nhất.

/** Lý do không cho thêm (null = được thêm). `available`: tồn bên giữ tồn trả về; undefined = không biết. */
/**
 * NT-BH-022 (17/11/2026): mã × ĐVT chưa có giá ở cửa hàng thì không bán (máy chủ từ chối POS_NO_PRICE). Hàng Nội bộ và mã không gửi
 * thuế (quà / bill Z 0đ) không cần giá.
 */
export function noPriceReason(product: CartProduct, unitName?: string): string | null {
  if (product.variant === 'internal' || product.sendTax === false) return null
  const unit = (unitName ? findSaleUnit(product.units, unitName) : null) ?? preferredSaleUnit(product.units)
  if (unit && unit.price !== null && unit.price > 0) return null
  return `${product.name}${unit ? ` (${unit.unit})` : ''} chưa có giá ở cửa hàng — báo kế toán khai giá.`
}

export function addBlockReason(state: CartState, product: CartProduct, available: number | undefined, qty = 1, unitName?: string): string | null {
  const noPrice = noPriceReason(product, unitName)
  if (noPrice) return noPrice
  if (available === undefined) return null
  const unit = (unitName ? findSaleUnit(product.units, unitName) : null) ?? preferredSaleUnit(product.units)
  if (!unit) return null
  const holders = state.tabs
    .map((t) => ({ no: t.no, qty: t.lines.filter((l) => l.product.sku === product.sku).reduce((s, l) => s + l.qty * l.ratio, 0) }))
    .filter((h) => h.qty > 0)
  const used = holders.reduce((s, h) => s + h.qty, 0)
  if (available - used >= qty * unit.ratio) return null
  if (!holders.length) return available > 0 ? `${product.name}: tồn ${available}, không đủ 1 ${unit.unit}.` : `${product.name} đã hết hàng.`
  const where = holders.map((h) => `Hoá đơn ${h.no} đang giữ ${h.qty}`).join(', ')
  return `Đã lấy hết tồn ${product.name} vào giỏ (tồn ${Math.max(available, 0)}) — ${where}.`
}
