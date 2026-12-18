import { useEffect } from 'react'
import { Navigate } from 'react-router-dom'
import { useFeatures } from '@/application/useBootstrap'
import { pageTabs, useCurrentPageTab } from '@/features/sale/legacy/pageTabs'
import TaxStatusPage from './TaxStatusPage'

// [2026-12-11 Võ Hoàng] NGHIEM-THU — NT-BH-118: công tắc BH17 "kế toán phát hành hoá đơn" bật → máy bán không có màn
// "Kiểm tra gửi thuế" (kế toán phát hành ở BH27). Mở thẳng đường /einvoice-status thì về màn bán; tab đã lưu từ trước thì
// tự đóng. Công tắc tắt (TGS): như cũ. (đóng góp)
export default function TaxStatusRoute() {
  const { invoiceHold } = useFeatures()
  const tab = useCurrentPageTab()
  useEffect(() => {
    if (invoiceHold && tab) pageTabs.close(tab.id)
  }, [invoiceHold, tab])
  if (!invoiceHold) return <TaxStatusPage />
  return tab ? null : <Navigate to="/" replace />
}
