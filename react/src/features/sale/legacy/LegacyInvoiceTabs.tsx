import { useState } from 'react'
import { toast } from 'sonner'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { useManualPromo } from '@/application/useBootstrap'
import { isLocked, MAX_TABS, toCartProduct, type InvoiceTab } from '@/features/cart/cartLogic'
import { useCart } from '@/features/cart/store'
import { PosButton } from '@/shared/ui/pos'
import { mauHieuUng, useHieuUng } from '../hieuUng'
import { ManualGiftDialog } from './ManualGiftDialog'

// Thanh tab hoá đơn giống màn POS cũ (.pos-compact-tabs): Hóa đơn 1, 2… · "+" · bên phải: Toàn cảnh, Thêm quà ngoài CTKM, Xóa giỏ.
// Đóng tab / xoá giỏ còn hàng thì hỏi lại (như màn mới).

type Pending = { kind: 'close' | 'clear'; tab: InvoiceTab } | null

export function LegacyInvoiceTabs({ focus, onToggleFocus }: { focus: boolean; onToggleFocus: () => void }) {
  const { tabs, activeId, switchTab, newTab, closeTab, resetTab } = useCart()
  const [pending, setPending] = useState<Pending>(null)
  const active = tabs.find((t) => t.id === activeId)
  const activeLocked = active ? isLocked(active) : false
  // [2026-12-04 Võ Hoàng] Nút bật / tắt hiệu ứng động — chỉ hiện khi giao diện đang chọn có hiệu ứng (đóng góp)
  const [coHieuUng] = useState(() => mauHieuUng() !== null)
  const { bat: hieuUngBat, doi: doiHieuUng } = useHieuUng()
  // [2026-12-04 01:35 PM Võ Hoàng] NT-BH-087 (C1): chỉ người kế toán chọn (bootstrap manualPromo) mới tặng quà ngoài CTKM; người khác thấy nút xám (đóng góp).
  const manualPromo = useManualPromo()
  const addManualGift = useCart((s) => s.addManualGift)
  const [giftOpen, setGiftOpen] = useState(false)

  function askOrRun(kind: 'close' | 'clear', tab: InvoiceTab) {
    if (tab.lines.length === 0) return kind === 'close' ? closeTab(tab.id) : undefined
    setPending({ kind, tab })
  }

  return (
    <div className="pos-compact-tabs-block">
      <div className="pos-compact-tabs">
        <div className="pos-compact-tabs__list" role="tablist" aria-label="Hoá đơn">
          {tabs.map((t) => (
            <PosButton
              key={t.id}
              variant="invoice-tab"
              active={t.id === activeId}
              role="tab"
              aria-selected={t.id === activeId}
              onClick={() => switchTab(t.id)}
            >
              <span>
                Hóa đơn {t.no}
                {t.lines.length > 0 && ` (${t.lines.length})`}
              </span>
              {tabs.length > 1 && !isLocked(t) && (
                <span
                  role="button"
                  tabIndex={-1}
                  aria-label={`Đóng hoá đơn ${t.no}`}
                  className="pos-compact-tab__close"
                  onClick={(e) => {
                    e.stopPropagation()
                    askOrRun('close', t)
                  }}
                >
                  ×
                </span>
              )}
            </PosButton>
          ))}
          <PosButton
            variant="invoice-tab-add"
            aria-label="Thêm hoá đơn"
            title={tabs.length >= MAX_TABS ? `Tối đa ${MAX_TABS} hoá đơn` : 'Thêm hoá đơn'}
            disabled={tabs.length >= MAX_TABS}
            onClick={newTab}
          >
            +
          </PosButton>
        </div>
        <div className="pos-compact-tabs__actions">
          <PosButton
            variant="focus"
            active={focus}
            title={focus ? 'Thoát toàn cảnh' : 'Toàn cảnh: thu gọn phần đầu và giữ khu vực thanh toán'}
            onClick={onToggleFocus}
          >
            {focus ? (
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                <path d="M4 8h4V4M20 8h-4V4M4 16h4v4M20 16h-4v4" />
              </svg>
            ) : (
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                <path d="M8 3H5a2 2 0 00-2 2v3M16 3h3a2 2 0 012 2v3M8 21H5a2 2 0 01-2-2v-3M16 21h3a2 2 0 002-2v-3" />
              </svg>
            )}
            <span>{focus ? 'Thoát toàn cảnh' : 'Toàn cảnh'}</span>
            {!focus && <span className="pos-compact-focus-btn__tag">Mới</span>}
          </PosButton>
          {coHieuUng && (
            <PosButton
              variant="focus"
              active={hieuUngBat}
              aria-pressed={hieuUngBat}
              title={hieuUngBat ? 'Tắt hiệu ứng động (giữ hình nền tĩnh) — máy này nhớ lựa chọn' : 'Bật hiệu ứng động của giao diện (tuyết rơi, trống đồng xoay…)'}
              onClick={doiHieuUng}
            >
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
                <path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1" />
              </svg>
              <span>{hieuUngBat ? 'Hiệu ứng: Bật' : 'Hiệu ứng: Tắt'}</span>
            </PosButton>
          )}
          {!active?.exchange && (
            <PosButton
              variant="menu-light"
              disabled={!manualPromo || !active || activeLocked}
              title={
                !manualPromo
                  ? 'Tài khoản này chưa được kế toán chọn tặng quà ngoài CTKM (BH18 thẻ Kiểm soát)'
                  : activeLocked
                    ? 'Hoá đơn đang chờ máy chủ xác nhận'
                    : 'Thêm một dòng quà 0đ ngoài chương trình khuyến mại — bắt nhập lý do, kế toán hậu kiểm'
              }
              onClick={() => setGiftOpen(true)}
            >
              Thêm quà ngoài CTKM
            </PosButton>
          )}
          <PosButton
            variant="menu-danger"
            aria-label="Xoá giỏ"
            disabled={!active || active.lines.length === 0 || activeLocked}
            title={!active || active.lines.length === 0 ? 'Giỏ đang trống' : activeLocked ? 'Hoá đơn đang chờ máy chủ xác nhận' : 'Xoá hết hàng trong giỏ'}
            onClick={() => active && askOrRun('clear', active)}
          >
            Xóa giỏ
          </PosButton>
        </div>
      </div>

      <ManualGiftDialog
        open={giftOpen}
        onOpenChange={setGiftOpen}
        onAdd={(g) => {
          if (!active) return
          addManualGift(active.id, toCartProduct(g.product), g.unitName, g.qty, g.reason)
          toast.success(`Đã thêm quà ngoài CTKM: ${g.product.name} × ${g.qty}`)
        }}
      />
      <ConfirmDialog
        open={pending !== null}
        onOpenChange={(open) => !open && setPending(null)}
        title={pending?.kind === 'close' ? `Đóng hoá đơn ${pending.tab.no}?` : 'Xoá hết hàng trong giỏ?'}
        description={pending && `Hoá đơn ${pending.tab.no} đang có ${pending.tab.lines.length} dòng hàng. Thao tác này không hoàn tác được.`}
        confirmLabel={pending?.kind === 'close' ? 'Đóng hoá đơn' : 'Xoá giỏ'}
        destructive
        onConfirm={() => {
          if (!pending) return
          if (pending.kind === 'close') closeTab(pending.tab.id)
          else resetTab(pending.tab.id)
          setPending(null)
        }}
      />
    </div>
  )
}
