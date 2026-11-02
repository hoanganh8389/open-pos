import { lazy } from 'react'
import { createBrowserRouter } from 'react-router-dom'
import { ROUTER_BASENAME as basename } from './boot'
import { NotFound, RootLayout } from './shell/RootLayout'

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
