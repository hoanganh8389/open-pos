import { lazy } from 'react'
import { createBrowserRouter } from 'react-router-dom'
import { ROUTER_BASENAME as basename } from './boot'
import { NotFound, RootLayout } from './shell/RootLayout'

// Màn prototype cũ, giữ nguyên tới khi làm lại theo lộ trình (docs 12).
const LegacyPos = lazy(() => import('./legacy/LegacyPos'))
const ApiCheckPage = lazy(() => import('@/features/dev/ApiCheckPage'))
// Màn bán hàng mới; khi đủ chức năng sẽ thay màn cũ ở /pos/.
const SaleScreen = lazy(() => import('@/features/sale/SaleScreen'))
// Màn sau bán. Đường dẫn khớp bảng chuyển trang cũ → React ở tgs_pos (TGS_POS_React_Shell::LEGACY_ROUTES).
const OrdersPage = lazy(() => import('@/features/orders/OrdersPage'))
const ReturnsPage = lazy(() => import('@/features/returns/ReturnsPage'))
const CustomersPage = lazy(() => import('@/features/customers/CustomersPage'))
const CustomerLookupPage = lazy(() => import('@/features/customers/CustomerLookupPage'))
const OverviewPage = lazy(() => import('@/features/overview/OverviewPage'))
const ShiftPage = lazy(() => import('@/features/shift/ShiftPage'))

export const router = createBrowserRouter(
  [
    {
      element: <RootLayout />,
      children: [
        { index: true, element: <LegacyPos /> },
        { path: 'sale', element: <SaleScreen /> },
        { path: 'orders', element: <OrdersPage /> },
        { path: 'returns', element: <ReturnsPage /> },
        { path: 'customers', element: <CustomersPage /> },
        { path: 'customer-lookup', element: <CustomerLookupPage /> },
        { path: 'overview', element: <OverviewPage /> },
        { path: 'shift', element: <ShiftPage /> },
        { path: 'dev/api', element: <ApiCheckPage /> },
        { path: '*', element: <NotFound /> },
      ],
    },
  ],
  { basename },
)
