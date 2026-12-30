import { useEffect, useState, type DragEvent } from 'react'
import { useTransferBadge } from '@/api/hooks/khoChuyen'
import { useFeatures } from '@/application/useBootstrap'
import { useOnlineBadge } from '@/api/hooks/online'
import { BOOT } from '@/infrastructure/posBoot'
import { ConfirmDialog } from '@/shared/overlay/ConfirmDialog'
import { PosButton, PosIconButton } from '@/shared/ui/pos'
import { SALES_TAB, pageTabs, usePageTabs, type PageTab } from './pageTabs'
import { transferFocus } from '@/features/khoChuyen/transferFocus'
import { alertOnlineFeedback } from '@/features/online/onlineFocus'

// Khối đầu trang (logo, menu, thẻ nhân viên) nay là component React: features/sale/header/PosHeader.tsx (25/11/2026).

/**
 * Thanh tab dưới menu như màn cũ: "Bán hàng" (gốc, luôn có) + tab ghim "Quản lý giao dịch thanh toán" + trang đã mở. Bấm để
 * chuyển, × để đóng, kéo thả đổi chỗ (tab ghim đứng yên), nút "Đóng tất cả" giữ lại Bán hàng và tab ghim.
 */
export function LegacyPageTabs() {
  const { tabs, active } = usePageTabs()
  // [2026-12-10 Võ Hoàng] chốt 09/12 đợt 2 mục 3: tab ghim "Phiếu chuyển kho" — số phiếu chờ nhận + đề nghị chờ shop duyệt, có số thì nhấp nháy.
  useEffect(() => pageTabs.pinRoute('Phiếu chuyển kho', 'internal-transfers'), [])
  const badge = useTransferBadge(true)
  // [2026-12-10 Võ Hoàng] NGHIEM-THU — NT-BH-109: tab ghim "Đơn online" — số đơn bot / lập tay đang chờ, có số thì nhấp nháy như Phiếu chuyển kho (đóng góp)
  // Công tắc BH17 "Đơn online" tắt (đơn vị không dùng) → không ghim, không hỏi số.
  const { onlineOrders } = useFeatures()
  useEffect(() => (onlineOrders ? pageTabs.pinRoute('Đơn online', 'online-orders') : pageTabs.unpinRoute('online-orders')), [onlineOrders])
  const online = useOnlineBadge(onlineOrders, alertOnlineFeedback)
  // [2026-12-24 Võ Hoàng] Góp ý 24/12: tab ghim "Chính sách bán hàng" — thu ngân xem chương trình đang chạy không phải mở menu (đóng góp)
  useEffect(() => pageTabs.pinRoute('Chính sách bán hàng', 'selling-policies'), [])
  // [2026-12-17 Võ Hoàng] Bấm tab "Phiếu chuyển kho" đang nháy số → màn lọc đúng các phiếu / đề nghị gây nháy (mọi ngày) (đóng góp)
  const openTab = (t: PageTab) => {
    if (t.pinned && t.route === 'internal-transfers' && badge.total > 0) transferFocus.set()
    pageTabs.activate(t.id)
  }
  const alertOf = (t: PageTab) => (!t.pinned ? 0 : t.route === 'internal-transfers' ? badge.total : t.route === 'online-orders' ? online : 0)
  const [drag, setDrag] = useState<string | null>(null)
  // [2026-11-25 Võ Hoàng] Đóng tab còn thay đổi chưa lưu (vd form đề nghị chuyển kho) thì hỏi lại — như đóng hoá đơn còn hàng.
  const [pendingClose, setPendingClose] = useState<{ tab: PageTab } | { all: number } | null>(null)
  const askClose = (t: PageTab) => (pageTabs.isDirty(t.id) ? setPendingClose({ tab: t }) : pageTabs.close(t.id))
  const askCloseAll = () => {
    const dirty = tabs.filter((t) => !t.pinned && pageTabs.isDirty(t.id)).length
    if (dirty) setPendingClose({ all: dirty })
    else pageTabs.closeAll()
  }
  const payments = BOOT?.legacyUrls?.payments
  useEffect(() => {
    if (payments) pageTabs.pin('Quản lý giao dịch thanh toán', payments)
  }, [payments])
  const closable = tabs.some((t) => !t.pinned)
  const dropProps = (id: string) => ({
    onDragOver: (e: DragEvent) => { if (drag) e.preventDefault() },
    onDrop: (e: DragEvent) => { e.preventDefault(); if (drag) pageTabs.move(drag, id); setDrag(null) },
  })
  return (
    <div id="pos-page-tabs" className="pos-page-tabs">
      <div id="pos-page-tabs-strip" className="pos-page-tabs__strip">
        <div role="tab" tabIndex={0} aria-selected={active === SALES_TAB} title="Bán hàng (tab cố định)"
          className={`pos-page-tab pos-page-tab--pinned${active === SALES_TAB ? ' is-active' : ''}`}
          onClick={() => pageTabs.activate(SALES_TAB)} onKeyDown={(e) => { if (e.key === 'Enter') pageTabs.activate(SALES_TAB) }} {...dropProps(SALES_TAB)}>
          <span className="pos-page-tab__label">Bán hàng</span>
        </div>
        {tabs.map((t) => (
          <div key={t.id} role="tab" tabIndex={0} aria-selected={active === t.id} data-tab-id={t.id}
            className={`pos-page-tab${active === t.id ? ' is-active' : ''}${t.pinned ? ' pos-page-tab--pinned' : ''}${alertOf(t) > 0 ? ' is-alert' : ''}`}
            title={t.pinned ? `${t.label} (tab cố định)` : `${t.label} — kéo để đổi chỗ`}
            draggable={!t.pinned} onDragStart={() => setDrag(t.id)} onDragEnd={() => setDrag(null)} {...dropProps(t.id)}
            onClick={() => openTab(t)} onKeyDown={(e) => { if (e.key === 'Enter') openTab(t) }}>
            <span className="pos-page-tab__label">{t.label}</span>
            {t.pinned && t.route === 'internal-transfers' && badge.total > 0 && (
              <span className="pos-page-tab__badge" aria-label={`${badge.receipts} phiếu chờ nhận, ${badge.approvals} đề nghị chờ duyệt`}
                title={`${badge.receipts} phiếu chờ nhận · ${badge.approvals} đề nghị chờ duyệt`}>
                ({badge.total})
              </span>
            )}
            {t.pinned && t.route === 'online-orders' && online > 0 && (
              <span className="pos-page-tab__badge" aria-label={`${online} đơn online đang chờ`} title={`${online} đơn online đang chờ`}>({online})</span>
            )}
            {!t.pinned && (
              <PosIconButton variant="page-tab-close" title={`Đóng ${t.label}`}
                onClick={(e) => { e.stopPropagation(); askClose(t) }}>×</PosIconButton>
            )}
          </div>
        ))}
      </div>
      {closable && (
        <PosButton variant="page-tabs-action" id="pos-page-tabs-close-all"
          title="Đóng mọi trang, giữ lại Bán hàng và Quản lý giao dịch thanh toán" onClick={askCloseAll}>
          Đóng tất cả
        </PosButton>
      )}
      <ConfirmDialog
        open={pendingClose !== null}
        onOpenChange={(o) => !o && setPendingClose(null)}
        title={pendingClose && 'tab' in pendingClose ? `Đóng ${pendingClose.tab.label}?` : 'Đóng tất cả trang?'}
        description={
          pendingClose && 'tab' in pendingClose
            ? 'Trang này đang có thay đổi chưa lưu. Đóng sẽ bỏ các thay đổi đó.'
            : `${pendingClose && 'all' in pendingClose ? pendingClose.all : 0} trang đang có thay đổi chưa lưu. Đóng sẽ bỏ các thay đổi đó.`
        }
        confirmLabel="Đóng, bỏ thay đổi"
        destructive
        onConfirm={() => {
          const p = pendingClose
          setPendingClose(null)
          if (p && 'tab' in p) pageTabs.close(p.tab.id)
          else if (p) pageTabs.closeAll()
        }}
      />
    </div>
  )
}
