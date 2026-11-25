import { formatVnd } from '@tgs/pos-core'
import { PosButton } from '@/shared/ui/pos'

// Hai dải báo trên bảng hàng: đang đổi hàng (#22) và đơn chưa rõ đã tạo hay chưa (Gửi lại / Bán dự phòng).

export function ExchangeBanner({ orderCode, credit, onDrop }: { orderCode: string; credit: number; onDrop: () => void }) {
  return (
    <div className="pos-exchange-banner" data-testid="exchange-banner">
      <span className="pos-exchange-banner__tag">Đổi trả</span>
      <span>
        Đang <strong>đổi hàng</strong> cho phiếu <strong>{orderCode}</strong> · trừ <strong>{formatVnd(credit)}</strong>
      </span>
      <PosButton variant="exchange-drop" title="Bỏ phần hoàn, quay lại bán hàng bình thường" onClick={onDrop}>
        Bỏ phần hoàn
      </PosButton>
    </div>
  )
}

type PendingOrderBannerProps = {
  sending: boolean
  /** Chú thích lỗi sau tiêu đề, dạng " (…)" — rỗng khi không có lỗi. */
  failureNote: string
  onFallbackSell: () => void
  onResend: () => void
}

export function PendingOrderBanner({ sending, failureNote, onFallbackSell, onResend }: PendingOrderBannerProps) {
  return (
    <div role="alert" className="pos-gift-approval-banner is-warning">
      {sending ? (
        <span>Đang gửi đơn…</span>
      ) : (
        <>
          <span>
            <strong>Chưa rõ đơn đã tạo hay chưa</strong>
            {failureNote}. Bấm Gửi lại: nếu đã tạo, máy chủ trả lại đúng đơn đó, không tạo trùng.
          </span>
          <PosButton variant="banner-action" onClick={onFallbackSell}>
            Bán dự phòng
          </PosButton>
          <PosButton variant="banner-action" onClick={onResend}>
            Gửi lại
          </PosButton>
        </>
      )}
    </div>
  )
}
