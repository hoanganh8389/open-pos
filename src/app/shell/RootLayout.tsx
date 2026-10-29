import { Suspense } from 'react'
import { Outlet } from 'react-router-dom'
import { FakeDataBanner } from './FakeDataBanner'

export function RootLayout() {
  return (
    // Dải cảnh báo ở trên, phần còn lại của màn cho trang (màn bán hàng dùng h-full để vừa khít).
    <div className="flex h-dvh flex-col">
      <FakeDataBanner />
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
