// [2026-12-09 Võ Hoàng] Ớt Chuông (chốt 09/12 mục 8): lý do bấm nhanh cho giảm tay / quà tay — hàng tươi sống giảm nhanh trong ngày;
// vẫn gõ tự do được. Kế toán xem lý do ở BH18 thẻ Kiểm soát như cũ (đóng góp)
import { PosButton } from '@/shared/ui/pos'

const QUICK_REASONS = ['Hàng sắp hỏng', 'Xả cuối ngày', 'Khách quen'] as const

export function QuickReasons({ onPick, disabled }: { onPick: (reason: string) => void; disabled?: boolean }) {
  return (
    <div className="flex flex-wrap gap-1.5" role="group" aria-label="Lý do bấm nhanh">
      {QUICK_REASONS.map((r) => (
        <PosButton key={r} variant="dropdown-action" disabled={disabled} onClick={() => onPick(r)}>
          {r}
        </PosButton>
      ))}
    </div>
  )
}
