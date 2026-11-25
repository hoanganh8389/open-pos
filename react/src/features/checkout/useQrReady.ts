import { useQuery } from '@tanstack/react-query'
import { qrGateway } from '@/api/qrGateway'

// Rà thao tác 25/11: shop chưa khai tài khoản nhận QR mà vẫn chọn Chuyển khoản / QR thì đơn được tạo (chờ thanh toán) rồi mới báo
// "Không tạo được mã QR" — đơn treo phải huỷ tay. Hỏi cổng trước, chưa dùng được thì khoá hình thức đó ở màn bán.

/** Câu báo khi cổng QR chưa dùng được; null = dùng được hoặc chưa biết (lỗi mạng: không chặn, cổng vẫn kiểm lúc tạo mã). */
export function useQrUnavailable(): string | null {
  const q = useQuery({ queryKey: ['qr-ready'], queryFn: () => qrGateway.ready(), staleTime: 5 * 60_000, retry: false })
  return q.data?.ready === false ? q.data.message || 'Shop chưa cấu hình tài khoản nhận chuyển khoản có hỗ trợ QR.' : null
}

/** Hình thức đi luồng mã QR khi chọn ở ô "Hình thức TT" (chuyển khoản cũng mở mã QR như màn cũ). */
export const usesQrGateway = (kind: string | undefined) => kind === 'qr' || kind === 'transfer'
