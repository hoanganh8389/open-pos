// [2026-11-25 Võ Hoàng] Màn Đăng ký max hàng mới: phiếu MH17 (kind new_item) của kế toán; phiếu cũ website chỉ xem (đóng góp)
import { LegacyNew } from './LegacyStockMax'
import { MaxRequestScreen } from './MaxRequestScreen'

// Thay pos-stock-max-new.php cho shop chạy POS React: shop ghi hàng chưa có mã (tên, mã NCC / barcode, ĐVT, quy cách) + max của
// chính shop; Core lập phiếu ở chi nhánh cha (bảng mặt hàng × shop, max của shop ở maxByShop). Kế toán gắn mã + duyệt ở MH17.
// Khác trang cũ: không còn ảnh / giá đề xuất / sản phẩm global (MH17 không có các trường này); kho không rà soát ở máy bán.
export default function StockMaxNewPage() {
  return <MaxRequestScreen kind="new_item" title="Đăng ký tồn max cho sản phẩm mới" legacy={<LegacyNew />} />
}
