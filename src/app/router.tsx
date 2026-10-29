import { lazy } from 'react'
import { createBrowserRouter } from 'react-router-dom'
import { NotFound, RootLayout } from './shell/RootLayout'

// basename lấy từ `base` của Vite: /pos trên WP (docs 04 §3), / ở bản demo.
const basename = import.meta.env.BASE_URL.replace(/\/$/, '') || '/'

// Màn prototype cũ, giữ nguyên tới khi làm lại theo lộ trình (docs 12).
const LegacyPos = lazy(() => import('./legacy/LegacyPos'))
const ApiCheckPage = lazy(() => import('@/features/dev/ApiCheckPage'))
// Màn bán hàng mới; khi đủ chức năng sẽ thay màn cũ ở /pos/.
const SaleScreen = lazy(() => import('@/features/sale/SaleScreen'))

export const router = createBrowserRouter(
  [
    {
      element: <RootLayout />,
      children: [
        { index: true, element: <LegacyPos /> },
        { path: 'sale', element: <SaleScreen /> },
        { path: 'dev/api', element: <ApiCheckPage /> },
        { path: '*', element: <NotFound /> },
      ],
    },
  ],
  { basename },
)
