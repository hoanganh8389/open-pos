// [2026-12-25 10:15 AM Võ Hoàng] NGHIEM-THU — NT-BH-145 (đóng góp). Gộp main→dev: tách khỏi api/hooks/online.ts (lớp api không gọi lên features)
import { toast } from 'sonner'
import { chime, onlineFocus } from '@/features/online/onlineFocus'
import { pageTabs } from './pageTabs'

/** Số đơn có phản hồi chưa xem tăng → chuông + thông báo "Xem" (mở tab Đơn online, lọc phản hồi). useOnlineBadge gọi; chạy cả khi đang ở màn bán. */
export function alertOnlineFeedback(added: number): void {
  chime()
  toast.warning(`Khách vừa phản hồi ${added} đơn online (sửa / huỷ / nhắn / khiếu nại).`, {
    duration: 15_000,
    action: { label: 'Xem', onClick: () => { onlineFocus.set(); const t = pageTabs.get().tabs.find((x) => x.route === 'online-orders'); if (t) pageTabs.activate(t.id) } },
  })
}
