import { Suspense } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { AppNav } from './AppNav'
import { FakeDataBanner } from './FakeDataBanner'
import { FallbackBanner } from '@/features/fallback/FallbackBanner'

export function RootLayout() {
  // Màn prototype cũ (/pos/prototype, chỉ bản mock) có menu riêng; màn bán ở /pos/ dùng menu chung.
  const legacy = useLocation().pathname === '/prototype'
  return (
    // Dải cảnh báo ở trên, phần còn lại của màn cho trang (màn bán hàng dùng h-full để vừa khít).
    <div className="flex h-dvh flex-col">
      <FakeDataBanner />
      <FallbackBanner />
      {!legacy && <AppNav />}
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
