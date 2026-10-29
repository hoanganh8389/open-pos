import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router-dom'
import { exchangeTicket } from '@/api/auth'
import { API_MODE, REAL_GROUPS } from '@/app/env'
import { Providers } from '@/app/providers'
import { router } from '@/app/router'
import './index.css'
import './assets/css/pos-tailwind-utilities.css'
import './assets/css/pos-tailwind.css'
import './assets/css/pos-inline.css'

async function start() {
  // Viết thẳng import.meta.env (không qua hằng ở module khác) để Vite thay giá trị lúc build
  // và bỏ hẳn nhánh này: bản build `real` không chứa MSW (docs 13 §5).
  if (import.meta.env.VITE_API_MODE !== 'real') {
    const { startMockApi } = await import('@/mocks/browser')
    await startMockApi(REAL_GROUPS)
  }
  // TODO(GĐ1): lấy vé SSO từ vỏ trang WP (D3). Fake chấp nhận mọi vé.
  // Đăng nhập lỗi (mất mạng…) vẫn phải hiện ứng dụng: giỏ hàng đã lưu trên máy vẫn xem được, các màn tự báo lỗi API.
  if (API_MODE !== 'real' && !REAL_GROUPS.includes('auth')) {
    await exchangeTicket('dev-ticket').catch((err: unknown) => console.warn('Đăng nhập thất bại:', err))
  }

  createRoot(document.getElementById('root')!).render(
    <StrictMode>
      <Providers>
        <RouterProvider router={router} />
      </Providers>
    </StrictMode>,
  )
}

void start()
