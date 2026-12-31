import { type Ref } from 'react'
import { Link } from 'react-router-dom'
import { KETOAN_MODULE } from '@/api/client'
import type { Bootstrap, Product } from '@/api/types'
import { skewMessage, skewWarn, useClockSkew } from '@/core/clockSkew'
import { PosField, PosInput, PosSelect } from '@/shared/ui/pos'
import { openShiftDialog } from '@/features/shift/shiftDialogStore'
import { LegacyProductSearch } from '../legacy/LegacyProductSearch'
import { payKeyOf } from '../payMethod'

// [2026-11-26 Võ Hoàng] Bỏ ô Lý do xuất: anh Hoàng chốt bán lẻ dùng tài khoản ngầm định, không chọn lý do xuất.
// Hàng ô ở đầu màn bán: Tìm sản phẩm | Số phiếu xuất · Ngày xuất · Ca làm việc · Hình thức TT · Nguồn bán,
// và dải cảnh báo mất kết nối / danh mục cũ. Chỉ hiển thị: mọi thay đổi đi ra qua các hàm on… của màn bán.

// Như màn cũ (pos-tailwind.js getCurrentInvoiceMeta): trước 12 giờ là ca Sáng, từ 12 giờ là ca Chiều.
const shiftOfHour = (h: number) => (h < 12 ? 'Sáng' : 'Chiều')
const dateLabel = (d: Date) =>
  `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`

export type PayOption = { value: string; label: string; kind: string; off: boolean }

type SaleToolbarProps = {
  boot: Bootstrap | undefined
  bootError: boolean
  locked: boolean
  searchRef: Ref<HTMLInputElement>
  onSelectProduct: (product: Product) => void
  onProductNotFound: (code: string) => void
  now: Date
  payOptions: readonly PayOption[]
  payMethod: string
  onPayMethodChange: (value: string) => void
  /** [2026-12-11 Võ Hoàng] Ô Hình thức TT (để màn bán đưa con trỏ vào khi chưa chọn). */
  payMethodRef?: Ref<HTMLSelectElement>
  /** > 0 = bấm Thanh toán khi chưa chọn hình thức: ô viền đỏ + nháy (số lần bấm, để nháy lại mỗi lần). 0 = bình thường. */
  payMissing?: number
  qrOff: string | null
  saleSource: string | undefined
  /** [2026-12-17 Võ Hoàng] hoá đơn từ đơn online: kênh lấy theo nguồn đơn, khoá không cho đổi (tránh chuyển sang kênh tại shop để tính KPI) (đóng góp). */
  saleSourceLocked?: boolean
  /** undefined = nguồn mặc định (dòng đầu danh sách). */
  onSaleSourceChange: (code: string | undefined) => void
}

export function SaleToolbar(props: SaleToolbarProps) {
  const { searchRef, onSelectProduct, onProductNotFound } = props
  return (
    <div className="pos-compact-toolbar-row">
      <div className="pos-compact-toolbar">
        <PosField label="Tìm sản phẩm" modifier="search">
          <LegacyProductSearch ref={searchRef} onSelect={onSelectProduct} onNotFound={onProductNotFound} />
        </PosField>
      </div>
      <SaleMetaFields {...props} />
    </div>
  )
}

// [2026-12-11 Võ Hoàng] Ghi phím tắt cạnh hình thức: "Tiền mặt (F7)" (đóng góp)
function withPayKey(options: readonly PayOption[], o: PayOption): string {
  const key = payKeyOf(options, o)
  return key ? `${o.label} (${key})` : o.label
}

function SaleMetaFields({ boot, bootError, locked, now, payOptions, payMethod, onPayMethodChange, payMethodRef, payMissing = 0, qrOff, saleSource, saleSourceLocked, onSaleSourceChange }: SaleToolbarProps) {
  const nextCode = boot?.reservedCodes.sale[0]
  return (
    <div className="pos-compact-meta-grid">
      <PosField label="Số phiếu xuất">
        <PosInput
          type="text"
          readOnly
          data-testid="invoice-code"
          title={KETOAN_MODULE ? 'Kế toán cấp số phiếu khi lưu đơn' : undefined}
          value={boot ? (nextCode ?? (KETOAN_MODULE ? 'Cấp khi lưu' : 'Hết dải số')) : bootError ? '—' : 'Đang tải…'}
        />
      </PosField>
      <PosField label="Ngày xuất">
        <PosInput type="text" readOnly value={dateLabel(now)} />
      </PosField>
      <PosField label="Ca làm việc">
        {boot && !boot.openShift ? (
          // [2026-11-25 Võ Hoàng] Mở ca ngay trên màn bán, không rời màn bán.
          // [2026-12-23 10:58 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 6: bật hộp thoại Mở ca (thay tab Chốt ca / route /shift) (đóng góp)
          <Link to="/shift" className="pos-compact-input pos-compact-input--attention" title="Bấm để mở ca"
            onClick={(e) => { e.preventDefault(); openShiftDialog() }}>
            Chưa mở ca — bấm để mở ca
          </Link>
        ) : (
          <PosInput
            type="text"
            readOnly
            title={boot?.openShift ? `Ca mở lúc ${new Date(boot.openShift.openedAt).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })}` : undefined}
            value={shiftOfHour(now.getHours())}
          />
        )}
      </PosField>
      <PosField label="Hình thức TT" htmlFor="pos-legacy-pay-method" modifier="payment">
        {/* [2026-12-11 Võ Hoàng] Mặc định trống "Chọn hình thức"; chưa chọn mà bấm Thanh toán → viền đỏ + nháy (key đổi để nháy lại) (đóng góp) */}
        <PosSelect
          key={payMissing > 0 ? `need-${payMissing}` : 'ok'}
          id="pos-legacy-pay-method"
          ref={payMethodRef}
          className={payMissing > 0 ? 'is-pay-missing' : undefined}
          aria-invalid={payMissing > 0 || undefined}
          aria-describedby={payMissing > 0 ? 'pos-pay-method-msg' : undefined}
          value={payMethod}
          onChange={(e) => onPayMethodChange(e.target.value)}
          title={qrOff ?? undefined}
        >
          <option value="" disabled>
            Chọn hình thức
          </option>
          {payOptions.map((o) => (
            <option key={o.value} value={o.value} disabled={o.off}>
              {o.off ? `${o.label} (chưa khai tài khoản QR)` : withPayKey(payOptions, o)}
            </option>
          ))}
        </PosSelect>
        {payMissing > 0 && (
          <span id="pos-pay-method-msg" role="alert" className="pos-pay-method-msg">
            Chọn hình thức thanh toán
          </span>
        )}
      </PosField>
      {boot && boot.saleSources.length > 0 && (
        <PosField label="Nguồn bán" htmlFor="sale-source" modifier="sale-source">
          <PosSelect
            id="sale-source"
            disabled={locked || saleSourceLocked}
            title={saleSourceLocked ? 'Đơn online: nguồn bán lấy theo kênh khách đặt, không đổi được' : undefined}
            value={saleSource ?? boot.saleSources[0]!.code}
            onChange={(e) => onSaleSourceChange(e.target.value === boot?.saleSources[0]?.code ? undefined : e.target.value)}
          >
            {boot.saleSources.map((x) => (
              <option key={x.code} value={x.code}>
                {x.name}
              </option>
            ))}
          </PosSelect>
        </PosField>
      )}
    </div>
  )
}

/** Dải cảnh báo dưới hàng ô: không nối được máy chủ, hoặc đang bán theo danh mục lưu trên máy. */
export function ConnectionWarning({ bootError, catalog }: { bootError: boolean; catalog: { source: string; savedAt: number; rejected?: string } | undefined }) {
  if (!(bootError || catalog?.source === 'stale')) return null
  const at = catalog ? new Date(catalog.savedAt).toLocaleString('vi-VN') : ''
  return (
    <div role="alert" className="pos-gift-approval-banner is-warning" data-testid="connection-warning">
      {bootError
        ? catalog
          ? `Không kết nối được máy chủ — đang dùng danh mục lưu trên máy (đồng bộ lần cuối lúc ${at})`
          : 'Không kết nối được máy chủ — máy chưa có danh mục, cần có mạng ở lần mở đầu tiên'
        // [2026-12-23] G1: kế toán gửi danh mục sai / bất thường → không dùng, báo rõ để thu ngân báo quản trị (khác mất mạng).
        : catalog?.rejected
          ? `Danh mục kế toán gửi về không hợp lệ nên máy không dùng — đang bán theo bản đồng bộ lần cuối lúc ${at}. Báo quản trị.`
          : `Không tải được danh mục mới — đang bán theo bản đồng bộ lần cuối lúc ${at}`}
    </div>
  )
}

// [2026-12-23 10:59 PM Võ Hoàng] NGHIEM-THU — chốt 23/12 mục 4: dải đỏ khi giờ máy chủ kế toán lệch giờ thật quá 1 phút (mã QR hết hạn sai) (đóng góp)
/** Dải cảnh báo lệch giờ máy chủ kế toán (đo ở bootstrap / header Date). Không đo được hoặc lệch ≤ 1 phút → không hiện. */
export function ClockSkewWarning() {
  const skewMs = useClockSkew((s) => s.skewMs)
  if (!skewWarn(skewMs)) return null
  return (
    <div role="alert" className="pos-gift-approval-banner is-rejected" data-testid="clock-skew-warning">
      {skewMessage(skewMs!)}
    </div>
  )
}
