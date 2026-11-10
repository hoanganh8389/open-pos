/**
 * Luật "quà phải là mã không gửi thuế" (tgs_pos TGS_POS_Gift_Tax_Guard; tgs_shop_management/docs/ma-hang-so-va-bien-the.md).
 *
 * "Không gửi thuế" gắn vào MÃ, không gắn vào chương trình hay từng lần bán: tồn thuế chỉ đúng khi mỗi mã đi trọn một
 * đường. Tặng mã có gửi thuế (thường là mã chính, có hoá đơn đầu vào) làm lệch tồn thuế, giá vốn.
 *   warn  (mặc định): vẫn ra đơn, báo thu ngân, ghi vào đơn để báo cáo.
 *   block           : chặn chốt đơn (GIFT_TAX_SKU).
 */
export type GiftTaxItem = { sku: string; name: string; qty: number }

type Line = { sku: string; name: string; unitQty: number; isGift?: boolean; sendTax?: boolean }

/** Dòng quà dùng mã còn gửi lên thuế, gộp theo mã (TGS_POS_Gift_Tax_Guard::offenders). */
export function giftTaxOffenders(lines: readonly Line[]): GiftTaxItem[] {
  const out = new Map<string, GiftTaxItem>()
  for (const l of lines) {
    if (!l.isGift || l.sendTax === false) continue
    const o = out.get(l.sku) ?? { sku: l.sku, name: l.name, qty: 0 }
    o.qty += l.unitQty
    out.set(l.sku, o)
  }
  return [...out.values()]
}

/** Câu báo thu ngân, cùng lời với TGS_POS_Gift_Tax_Guard::message. */
export function giftTaxMessage(items: readonly { sku: string; name: string }[], blocked: boolean): string {
  const list = items.map((o) => o.sku + (o.name ? ` (${o.name})` : '')).join(', ')
  return (
    `${blocked ? 'Không ra được đơn: ' : 'Lưu ý: '}quà phải là mã quà không gửi thuế. Đang tặng mã có gửi thuế: ${list}. ` +
    'Chọn mã quà của sản phẩm đó; hết quà thì nhờ quản lý lập phiếu chuyển đổi.'
  )
}
