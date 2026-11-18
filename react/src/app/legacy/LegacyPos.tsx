import { ToastProvider } from '@/components/Toast'
import POS from '@/pages/POS'

// Bọc màn bán hàng của prototype (JS) cùng ToastProvider cũ của nó.
export default function LegacyPos() {
  return (
    <ToastProvider>
      <POS />
    </ToastProvider>
  )
}
