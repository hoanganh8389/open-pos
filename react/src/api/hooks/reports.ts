import { useAllOrders, useAllReturns } from './backoffice'

// Nguồn số liệu của các báo cáo bán hàng (Báo cáo bán hàng, Tổng hợp bán hàng, Thu tiền bán hàng, Theo danh mục, Doanh số theo
// ngày): đơn đã hoàn tất của chi nhánh (GET /pos/reports/orders?status=completed) + phiếu hoàn (GET /pos/returns) trong khoảng
// ngày, tải hết các trang rồi gom trên máy. Module pos của kế toán chưa có endpoint báo cáo theo dòng hàng nên chưa gom ở máy chủ.

export type ReportRange = { from: string; to: string }

export function useSalesReportSource(range: ReportRange) {
  const orders = useAllOrders({ ...range, status: 'completed' })
  const returns = useAllReturns(range)
  return {
    orders: orders.data?.orders,
    returns: returns.data?.items,
    ready: !!orders.data && !!returns.data,
    error: orders.error ?? returns.error,
    /** Khoảng ngày có quá nhiều đơn / phiếu, chưa tải hết (mỗi loại tối đa 25 trang × 200). */
    truncated: !!orders.data?.truncated || !!returns.data?.truncated,
    fetching: orders.isFetching || returns.isFetching,
    refetch: () => {
      void orders.refetch()
      void returns.refetch()
    },
  }
}
