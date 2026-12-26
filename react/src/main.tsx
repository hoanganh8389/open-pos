import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { RouterProvider } from 'react-router-dom'
import { exchangeTicket } from '@/api/auth'
import { KETOAN_MODULE } from '@/api/client'
import { useSession } from '@/api/session'
import { BOOT } from '@/infrastructure/posBoot'
import { API_MODE, REAL_GROUPS } from '@/app/env'
import { Providers } from '@/app/providers'
import { router } from '@/app/router'
import { installStaleChunkReload } from '@/app/staleChunk'
import { syncOfflineShell } from '@/infrastructure/offlineShell'
import './index.css'
import './assets/css/pos-tailwind-utilities.css'
import './assets/css/pos-tailwind.css'
import './assets/css/pos-inline.css'
import './assets/css/pos-react-legacy.css'

async function start() {
  // [2026-11-26 Võ Hoàng] Vừa cập nhật bản POS mà tab còn mở: tệp màn cũ không còn → tự tải lại lấy bản mới (đóng góp)
  installStaleChunkReload()
  // Viết thẳng import.meta.env (không qua hằng ở module khác) để Vite thay giá trị lúc build
  // và bỏ hẳn nhánh này: bản build `real` không chứa MSW (docs 13 §5).
  // [2026-12-23] RULE-4-F1 (chủ chốt 23/12): bản `hybrid` (bản dựng cho vỏ WP, commit ở dist) cũng không chứa MSW — mọi yêu cầu
  // đi API thật. MSW chỉ còn ở bản mock (npm run dev, e2e, e2e:wp). Cùng điều kiện với route /dev/api ở app/router.tsx.
  if (import.meta.env.VITE_API_MODE !== 'hybrid' && import.meta.env.VITE_API_MODE !== 'real') {
    const { startMockApi } = await import('@/mocks/browser')
    await startMockApi(REAL_GROUPS)
  }
  // Vé SSO do trang vỏ WP ký (D3). Chạy ngoài WP với fake auth thì dùng vé giả (fake chấp nhận mọi vé).
  // Đăng nhập lỗi (mất mạng…) vẫn phải hiện ứng dụng: giỏ hàng đã lưu trên máy vẫn xem được, các màn tự báo lỗi API.
  // Gốc API là module pos của kế toán (…/api/v1/m): phiên phải là phiên Core thật (vé WP → /api/v1/auth/wp-sso), không vé giả.
  const fakeAuth = API_MODE !== 'real' && !REAL_GROUPS.includes('auth') && !KETOAN_MODULE
  const ticket = BOOT?.ticket ?? (fakeAuth ? 'dev-ticket' : null)
  if (ticket) {
    await exchangeTicket(ticket).catch((err: unknown) => {
      console.warn('Đăng nhập thất bại:', err)
      // [2026-12-01 01:40 PM Võ Hoàng] NT-BH-077 (L1/L6): kế toán mất lúc mở trang — vẫn giữ cửa hàng của trang vỏ (bản ca bán lưu trên máy,
      // gửi bù đúng chi nhánh); có mạng lại thì máy tự xin vé mới (api/auth.ts renewKetoanSession).
      if (BOOT?.branchCode) useSession.setState({ branchCode: BOOT.branchCode, branches: [{ code: BOOT.branchCode, name: BOOT.branchCode }] })
    })
  }

  // [2026-12-26 Võ Hoàng] G9a: shop nguồn `local` — service worker giữ vỏ để mở được máy bán khi mất mạng; shop ketoan gỡ nếu còn sót (đóng góp)
  void syncOfflineShell(BOOT, import.meta.env.VITE_API_MODE !== 'hybrid' && import.meta.env.VITE_API_MODE !== 'real')
  createRoot(document.getElementById('root')!).render(
    <StrictMode>
      <Providers>
        <RouterProvider router={router} />
      </Providers>
    </StrictMode>,
  )
}

void start()
