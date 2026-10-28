import { Suspense } from 'react'
import { Outlet } from 'react-router-dom'
import { FakeDataBanner } from './FakeDataBanner'

export function RootLayout() {
  return (
    <>
      <FakeDataBanner />
      <Suspense fallback={<div className="p-4 text-sm text-muted-foreground">Đang tải…</div>}>
        <Outlet />
      </Suspense>
    </>
  )
}

export function NotFound() {
  return <div className="flex min-h-screen items-center justify-center text-muted-foreground">404 - Không có trang này</div>
}
