import { useCallback } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { REACT_ROUTE_BY_HASH, SALES_TAB, isRemovedPage, pageTabs, type ReactRoute } from '../legacy/pageTabs'
import { headerData } from './headerData'

// [2026-11-25 Võ Hoàng] Mở trang con từ màn bán như mục menu: trong vỏ WP (có thanh tab trang) thì thành TAB ngay trên màn bán,
// giỏ hàng nằm sẵn phía sau; chạy ngoài vỏ WP (dev, e2e — không có thanh tab) hoặc đang mở riêng một màn (/pos/orders…) thì
// chuyển route như trước.

/** Đang ở màn bán có thanh tab trang (vỏ WP, đường "/"). */
export function inTabbedSaleScreen(pathname: string): boolean {
  return pathname === '/' && headerData() !== null
}

/** `openPage(nhãn tab, route[, đường dẫn khi không mở được tab])` — trả true nếu đã mở thành tab. */
export function useOpenPage() {
  const navigate = useNavigate()
  const { pathname } = useLocation()
  return useCallback(
    // [2026-12-09 Võ Hoàng] `param`: tham số riêng của tab (vd SĐT khách để màn Khách hàng chọn sẵn) — mỗi tham số một tab (đóng góp)
    (label: string, route: ReactRoute, path = `/${route}`, param?: string) => {
      if (inTabbedSaleScreen(pathname)) {
        pageTabs.open(label, param ? { route, param } : { route })
        return true
      }
      void navigate(path)
      return false
    },
    [navigate, pathname],
  )
}

/** Về bán hàng: trang con đang là tab trên màn bán → chuyển sang tab Bán hàng; đang mở riêng một màn → về màn bán ("/"). */
export function useBackToSale() {
  const navigate = useNavigate()
  const { pathname } = useLocation()
  return useCallback(() => {
    pageTabs.activate(SALES_TAB)
    if (pathname !== '/') void navigate('/')
  }, [navigate, pathname])
}

/** Mở trang của mục menu như màn cũ: `#…` có màn React → màn đó; trang có màn React → component; còn lại trang cũ trong khung. */
export function openMenuItem(label: string, url: string) {
  const hashRoute = REACT_ROUTE_BY_HASH[url]
  if (hashRoute) {
    pageTabs.open(label, { route: hashRoute })
    return
  }
  // [2026-12-02 Võ Hoàng] ot-chuong: mục menu cũ trỏ tới màn đã bỏ → không làm gì (không chuyển trang) (đóng góp)
  if (isRemovedPage(url, typeof location === 'undefined' ? undefined : location.origin)) return
  if (!pageTabs.open(label, url)) window.location.href = url
}
