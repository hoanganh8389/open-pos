// [2026-12-04 01:35 PM Võ Hoàng] NGHIEM-THU — NT-BH-087 (C1 / C5 / C9): hộp "Thêm quà ngoài CTKM" — chọn hàng, SL, ĐVT, lý do bắt buộc (đóng góp)
import { useState } from 'react'
import { useStock } from '@/api/hooks'
import type { Product } from '@/api/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { cleanReason, MANUAL_REASON_MAX, toCartProduct } from '@/features/cart/cartLogic'
import { QuickReasons } from './QuickReasons'
import { PosSelect } from '@/shared/ui/pos'
import { preferredSaleUnit } from '@tgs/pos-core'
import { LegacyProductSearch } from './LegacyProductSearch'

// Quà ngoài CTKM: dòng 0đ xuất kho quà KKM (như quà khuyến mại, NT-BH-028), kế toán hậu kiểm ở BH18 thẻ Kiểm soát. Không trần số lượng (C4).

export type ManualGiftInput = { product: Product; unitName: string; qty: number; reason: string }

type Props = { open: boolean; onOpenChange: (open: boolean) => void; onAdd: (gift: ManualGiftInput) => void }

export function ManualGiftDialog(p: Props) {
  return (
    <Dialog open={p.open} onOpenChange={p.onOpenChange}>
      {p.open && <ManualGiftForm {...p} />}
    </Dialog>
  )
}

function ManualGiftForm({ onOpenChange, onAdd }: Props) {
  const [product, setProduct] = useState<Product | null>(null)
  const [unitName, setUnitName] = useState('')
  const [qtyText, setQtyText] = useState('1')
  const [reasonText, setReasonText] = useState('')
  const units = product ? toCartProduct(product).units : []
  // Tồn ở kho quà (KKM) của cửa hàng — chỉ để thu ngân biết; máy chủ kiểm lại khi nhận đơn.
  const stock = useStock(product ? [product.sku] : [], 'gift')
  const giftStock = product ? stock.data?.find((s) => s.sku === product.sku)?.available : undefined
  const qty = Number(qtyText.trim())
  const reason = cleanReason(reasonText)
  const problem = !product
    ? 'Chọn hàng tặng.'
    : !Number.isInteger(qty) || qty <= 0
      ? 'Số lượng phải là số nguyên lớn hơn 0.'
      : !reason
        ? reasonText.trim().length > MANUAL_REASON_MAX
          ? `Lý do tối đa ${MANUAL_REASON_MAX} ký tự.`
          : 'Phải nhập lý do tặng.'
        : null
  function pick(p: Product) {
    setProduct(p)
    setUnitName(preferredSaleUnit(toCartProduct(p).units)?.unit ?? p.unitName)
  }
  function save() {
    if (problem || !product || !reason) return
    onAdd({ product, unitName, qty, reason })
    onOpenChange(false)
  }
  return (
    <DialogContent className="sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>Thêm quà ngoài CTKM</DialogTitle>
        <DialogDescription>Dòng quà 0đ, xuất kho quà của cửa hàng. Kế toán xem người tặng và lý do ở BH18 thẻ Kiểm soát.</DialogDescription>
      </DialogHeader>
      <div className="grid gap-3">
        <div className="grid gap-1">
          <Label>Hàng tặng</Label>
          <LegacyProductSearch onSelect={pick} />
          {product ? (
            <p className="text-sm">
              <strong>{product.sku}</strong> · {product.name}
              {giftStock !== undefined && <span className="text-muted-foreground"> · tồn kho quà {giftStock}</span>}
            </p>
          ) : (
            <p className="text-sm text-muted-foreground">Gõ mã / tên rồi chọn một mặt hàng.</p>
          )}
        </div>
        <div className="grid grid-cols-2 gap-3">
          <div className="grid gap-1">
            <Label htmlFor="pos-manual-gift-qty">Số lượng</Label>
            <Input id="pos-manual-gift-qty" inputMode="numeric" value={qtyText} onChange={(e) => setQtyText(e.target.value)} />
          </div>
          <div className="grid gap-1">
            <Label htmlFor="pos-manual-gift-unit">ĐVT</Label>
            <PosSelect id="pos-manual-gift-unit" disabled={units.length <= 1} value={unitName} onChange={(e) => setUnitName(e.target.value)}>
              {(units.length ? units : [{ unit: unitName || '—', ratio: 1 }]).map((u) => (
                <option key={u.unit} value={u.unit}>
                  {u.unit}
                </option>
              ))}
            </PosSelect>
          </div>
        </div>
        <div className="grid gap-1">
          <Label htmlFor="pos-manual-gift-reason">Lý do tặng (bắt buộc)</Label>
          {/* Ớt Chuông 09/12 mục 8: bấm lý do có sẵn điền vào ô */}
          <QuickReasons onPick={setReasonText} />
          <Textarea
            id="pos-manual-gift-reason"
            rows={2}
            maxLength={MANUAL_REASON_MAX}
            value={reasonText}
            placeholder="Ví dụ: khai trương, khách VIP…"
            onChange={(e) => setReasonText(e.target.value)}
          />
          <span className="text-right text-xs text-muted-foreground">
            {reasonText.trim().length}/{MANUAL_REASON_MAX}
          </span>
        </div>
        {problem && product && (
          <p className="text-sm text-destructive" role="alert">
            {problem}
          </p>
        )}
      </div>
      <DialogFooter>
        <Button variant="outline" onClick={() => onOpenChange(false)}>
          Huỷ
        </Button>
        <Button onClick={save} disabled={!!problem}>
          Thêm quà
        </Button>
      </DialogFooter>
    </DialogContent>
  )
}
