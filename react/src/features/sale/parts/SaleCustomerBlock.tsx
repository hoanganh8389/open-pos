import type { Ref } from 'react'
import type { CartCustomer } from '@/features/cart/cartLogic'
import { PosButton, PosField, PosInput } from '@/shared/ui/pos'
import { useOpenPage } from '../header/openPage'
import { LegacyCustomerSearch } from '../legacy/LegacyCustomerSearch'
import { formatPoints } from '@/features/loyalty/formatPoints'

// Khối khách hàng ở chân màn bán (như màn cũ): ô tìm khách (F4) + 3 nút tra cứu, bên phải 5 ô thông tin khách chỉ đọc
// (Mã KH / Tên KH / Địa chỉ / MST / Email — sửa ở màn Khách hàng).
// [2026-11-25 Võ Hoàng] 3 nút tra cứu mở trang thành TAB trên màn bán như mục menu (không rời màn bán); ngoài vỏ WP thì chuyển route.

// [2026-11-28 09:25 PM Võ Hoàng] Thử giao diện 28/11: chọn khách thành viên chỉ thấy điểm / hạng trong hộp Khuyến mãi → hiện ngay ở
// khối Khách hàng (hạng · điểm đang có · điểm đơn này sẽ tích) (đóng góp)
/** Điểm thành viên của khách đang chọn (từ useTabLoyalty); không truyền / khách không có hồ sơ điểm → không hiện. */
export type CustomerPoints = { tierName: string; available: number; earn: number; label: string }

type Props = {
  customerRef: Ref<HTMLInputElement>
  customer: CartCustomer | undefined
  points?: CustomerPoints | null
}

const fmtPts = formatPoints

export function SaleCustomerBlock({ customerRef, customer: c, points }: Props) {
  const openPage = useOpenPage()
  return (
    <div className="pos-compact-customer">
      <div className="pos-compact-customer__grid">
        <div className="pos-compact-customer__main">
          <LegacyCustomerSearch ref={customerRef} />
          <div className="pos-compact-customer__actions pos-compact-customer__actions--inline">
            <PosButton variant="customer-action" className="w-full" onClick={() => openPage('Đơn hàng', 'orders')}>
              Khách mua hôm nay
            </PosButton>
            <PosButton
              variant="customer-action"
              title={c?.phone ? 'Lịch sử mua của khách đang chọn — chỉ tại shop này' : 'Mở sổ khách hàng của shop này'}
              onClick={() => openPage('Khách hàng', 'customers', c?.phone ? `/customers?q=${encodeURIComponent(c.phone)}` : '/customers')}
            >
              Lịch sử khách tại shop
            </PosButton>
            <PosButton variant="customer-action" title="Tra lịch sử mua của khách trên toàn hệ thống, gồm cả shop này" onClick={() => openPage('Tra cứu lịch sử toàn quốc', 'customer-lookup')}>
              Lịch sử toàn quốc
            </PosButton>
          </div>
          {points && c?.id && (
            <p className="pos-compact-customer__points" aria-label="Điểm thành viên">
              <b>{points.tierName}</b> · có <b>{fmtPts(points.available)}</b> {points.label}
              {points.earn > 0 && <> · đơn này +{fmtPts(points.earn)}</>}
            </p>
          )}
        </div>
        <div className="pos-compact-customer__details pos-compact-customer__details--roomy">
          {(
            [
              ['Mã KH', c ? (c.id ? c.phone || c.id : 'Khách mới') : 'KL'],
              ['Tên KH', c?.name ?? 'Bán cho người tiêu dùng'],
              ['Địa chỉ', ''],
              ['MST', c?.taxCode ?? ''],
              ['Email', ''],
            ] as const
          ).map(([label, value]) => (
            <PosField key={label} label={label} modifier={label === 'Email' ? 'wide' : undefined}>
              <div className="pos-compact-field__input-wrap">
                <PosInput variant="inline-edit" type="text" readOnly value={value} />
                {label !== 'Mã KH' && (
                  <PosButton variant="field-edit" disabled title="Sửa thông tin khách ở màn Khách hàng (máy bán nối kế toán chưa sửa tại chỗ)">
                    Sửa
                  </PosButton>
                )}
              </div>
            </PosField>
          ))}
        </div>
      </div>
    </div>
  )
}
