import type { Ref } from 'react'
import type { CartCustomer } from '@/features/cart/cartLogic'
import { PosButton, PosField, PosInput } from '@/shared/ui/pos'
import { LegacyCustomerSearch } from '../legacy/LegacyCustomerSearch'

// Khối khách hàng ở chân màn bán (như màn cũ): ô tìm khách (F4) + 3 nút tra cứu, bên phải 5 ô thông tin khách chỉ đọc
// (Mã KH / Tên KH / Địa chỉ / MST / Email — sửa ở màn Khách hàng).

type Props = {
  customerRef: Ref<HTMLInputElement>
  customer: CartCustomer | undefined
  /** Mở màn tra cứu (đường dẫn trong máy bán). */
  onNavigate: (path: string) => void
}

export function SaleCustomerBlock({ customerRef, customer: c, onNavigate }: Props) {
  return (
    <div className="pos-compact-customer">
      <div className="pos-compact-customer__grid">
        <div className="pos-compact-customer__main">
          <LegacyCustomerSearch ref={customerRef} />
          <div className="pos-compact-customer__actions pos-compact-customer__actions--inline">
            <PosButton variant="customer-action" className="w-full" onClick={() => onNavigate('/orders')}>
              Khách mua hôm nay
            </PosButton>
            <PosButton
              variant="customer-action"
              title={c?.phone ? 'Lịch sử mua của khách đang chọn — chỉ tại shop này' : 'Mở sổ khách hàng của shop này'}
              onClick={() => onNavigate(c?.phone ? `/customers?q=${encodeURIComponent(c.phone)}` : '/customers')}
            >
              Lịch sử khách tại shop
            </PosButton>
            <PosButton variant="customer-action" title="Tra lịch sử mua của khách trên toàn hệ thống, gồm cả shop này" onClick={() => onNavigate('/customer-lookup')}>
              Lịch sử toàn quốc
            </PosButton>
          </div>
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
