import { Suspense, useEffect, useLayoutEffect } from 'react'
import { toast } from 'sonner'
import { ROUTER_BASENAME } from '@/app/boot'
import { hydrateCart } from '@/features/cart/store'
import { legacyHeaderHtml } from '@/features/sale/legacy/legacyHeaderHtml'
import { Outlet, useLocation } from 'react-router-dom'
import { AppNav } from './AppNav'
import { FakeDataBanner } from './FakeDataBanner'
import { FallbackBanner } from '@/features/fallback/FallbackBanner'

export function RootLayout() {
  // Màn prototype cũ (/pos/prototype, chỉ bản mock) có menu riêng; màn bán ở /pos/ dùng menu chung.
  const location = useLocation()
  const legacy = location.pathname === '/prototype'
  // Trang chính luôn là /pos/ (có "/" cuối): router với basename /pos đưa "/" về /pos — service worker (phần còn giả) chỉ phục vụ
  // trang dưới /pos/, tải lại ở /pos thì mất. Thêm "/" cuối ngay tại chỗ, không tải lại trang.
  useLayoutEffect(() => {
    const base = ROUTER_BASENAME.replace(/\/$/, '')
    if (base && window.location.pathname === base) window.history.replaceState(window.history.state, '', `${base}/${window.location.search}${window.location.hash}`)
  }, [location])
  // Nạp giỏ ngay khi vào máy bán, ở bất kỳ màn nào (vd mở thẳng /pos/orders rồi bấm "Đổi hàng"): nếu chỉ nạp khi màn bán mở thì
  // hoá đơn đổi hàng tạo trước đó bị giỏ đã lưu đè mất (rà thao tác 25/11). hydrateCart chỉ chạy một lần.
  useEffect(() => {
    void hydrateCart(() => toast.warning('Trình duyệt không cho lưu giỏ hàng: tải lại trang sẽ mất giỏ.'))
  }, [])
  return (
    // Dải cảnh báo ở trên, phần còn lại của màn cho trang (màn bán hàng dùng h-full để vừa khít).
    <div className="flex h-dvh flex-col">
      <FakeDataBanner />
      <FallbackBanner />
      {/* Màn bán trong vỏ WP có menu kiểu màn cũ (LegacyHeader) — không hiện thêm thanh menu React. */}
      {!legacy && !(location.pathname === '/' && legacyHeaderHtml()) && <AppNav />}
      <div className="min-h-0 flex-1 overflow-auto">
        <Suspense fallback={<div className="p-4 text-sm text-muted-foreground">Đang tải…</div>}>
          <Outlet />
        </Suspense>
      </div>
    </div>
  )
}

export function NotFound() {
  return <div className="flex min-h-screen items-center justify-center text-muted-foreground">404 - Không có trang này</div>
}
