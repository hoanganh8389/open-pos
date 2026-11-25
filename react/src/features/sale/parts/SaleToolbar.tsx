import { useState, type Ref } from 'react'
import { Link } from 'react-router-dom'
import { KETOAN_MODULE } from '@/api/client'
import type { Bootstrap, Product } from '@/api/types'
import { PosButton, PosField, PosInput, PosSelect } from '@/shared/ui/pos'
import { useOpenPage } from '../header/openPage'
import { LegacyProductSearch } from '../legacy/LegacyProductSearch'

// Hàng ô ở đầu màn bán (như màn cũ): Lý do xuất · Tìm sản phẩm | Số phiếu xuất · Ngày xuất · Ca làm việc · Hình thức TT · Nguồn bán,
// và dải cảnh báo mất kết nối / danh mục cũ. Chỉ hiển thị: mọi thay đổi đi ra qua các hàm on… của màn bán.

// Như màn cũ (pos-tailwind.js getCurrentInvoiceMeta): trước 12 giờ là ca Sáng, từ 12 giờ là ca Chiều.
const shiftOfHour = (h: number) => (h < 12 ? 'Sáng' : 'Chiều')
const dateLabel = (d: Date) =>
  `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}/${d.getFullYear()} ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`

export type ExportReason = { code: string; label: string }
export type PayOption = { value: string; label: string; kind: string; off: boolean }

type SaleToolbarProps = {
  boot: Bootstrap | undefined
  bootError: boolean
  locked: boolean
  reasons: readonly ExportReason[]
  reasonCode: string
  onExportReasonChange: (code: string) => void
  searchRef: Ref<HTMLInputElement>
  onSelectProduct: (product: Product) => void
  onProductNotFound: (code: string) => void
  now: Date
  payOptions: readonly PayOption[]
  payMethod: string
  onPayMethodChange: (value: string) => void
  qrOff: string | null
  saleSource: string | undefined
  /** undefined = nguồn mặc định (dòng đầu danh sách). */
  onSaleSourceChange: (code: string | undefined) => void
}

export function SaleToolbar(props: SaleToolbarProps) {
  const { locked, reasons, reasonCode, onExportReasonChange, searchRef, onSelectProduct, onProductNotFound } = props
  return (
    <div className="pos-compact-toolbar-row">
      <div className="pos-compact-toolbar">
        <ExportReasonField reasons={reasons} value={reasonCode} disabled={locked} onChange={onExportReasonChange} />
        <PosField label="Tìm sản phẩm" modifier="search">
          <LegacyProductSearch ref={searchRef} onSelect={onSelectProduct} onNotFound={onProductNotFound} />
        </PosField>
      </div>
      <SaleMetaFields {...props} />
    </div>
  )
}

/** Ô "Lý do xuất": nút trông như ô nhập, bấm mở danh sách mã lý do (như menu màn cũ). */
function ExportReasonField({ reasons, value, disabled, onChange }: { reasons: readonly ExportReason[]; value: string; disabled: boolean; onChange: (code: string) => void }) {
  const [open, setOpen] = useState(false)
  return (
    <PosField label="Lý do xuất" modifier="export-reason">
      <div className="pos-export-reason">
        <PosButton
          variant="select-trigger"
          aria-label="Lý do xuất"
          aria-expanded={open}
          disabled={disabled}
          title={reasons.find((r) => r.code === value)?.label}
          onClick={() => setOpen((o) => !o)}
          onBlur={() => setOpen(false)}
        >
          {value}
        </PosButton>
        {open && (
          <div className="pos-export-reason__list" onMouseDown={(e) => e.preventDefault()}>
            {reasons.map((r) => (
              <PosButton
                key={r.code}
                variant="list-item"
                active={r.code === value}
                onClick={() => {
                  onChange(r.code)
                  setOpen(false)
                }}
              >
                <span className="pos-export-reason__item-code">{r.code}</span>
                <span className="pos-export-reason__item-label">{r.label}</span>
              </PosButton>
            ))}
          </div>
        )}
      </div>
    </PosField>
  )
}

function SaleMetaFields({ boot, bootError, locked, now, payOptions, payMethod, onPayMethodChange, qrOff, saleSource, onSaleSourceChange }: SaleToolbarProps) {
  const nextCode = boot?.reservedCodes.sale[0]
  const openPage = useOpenPage()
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
          // [2026-11-25 Võ Hoàng] Mở ca thành tab Chốt ca trên màn bán (như menu), không rời màn bán; ngoài vỏ WP thì sang /shift.
          <Link to="/shift" className="pos-compact-input pos-compact-input--attention" title="Bấm để mở ca"
            onClick={(e) => { e.preventDefault(); openPage('Chốt ca', 'shift') }}>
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
        <PosSelect id="pos-legacy-pay-method" value={payMethod} onChange={(e) => onPayMethodChange(e.target.value)} title={qrOff ?? undefined}>
          {payOptions.map((o) => (
            <option key={o.value} value={o.value} disabled={o.off}>
              {o.off ? `${o.label} (chưa khai tài khoản QR)` : o.label}
            </option>
          ))}
        </PosSelect>
      </PosField>
      {boot && boot.saleSources.length > 0 && (
        <PosField label="Nguồn bán" htmlFor="sale-source" modifier="sale-source">
          <PosSelect
            id="sale-source"
            disabled={locked}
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
export function ConnectionWarning({ bootError, catalog }: { bootError: boolean; catalog: { source: string; savedAt: number } | undefined }) {
  if (!(bootError || catalog?.source === 'stale')) return null
  return (
    <div role="alert" className="pos-gift-approval-banner is-warning">
      {bootError
        ? catalog
          ? `Không kết nối được máy chủ — đang dùng danh mục lưu trên máy (lưu lúc ${new Date(catalog.savedAt).toLocaleString('vi-VN')})`
          : 'Không kết nối được máy chủ — máy chưa có danh mục, cần có mạng ở lần mở đầu tiên'
        : `Không tải được danh mục mới — đang bán theo bản lưu lúc ${new Date(catalog!.savedAt).toLocaleString('vi-VN')}`}
    </div>
  )
}
