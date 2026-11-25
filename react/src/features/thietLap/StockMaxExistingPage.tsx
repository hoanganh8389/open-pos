// [2026-11-25 Võ Hoàng] Màn Đăng ký max hàng có sẵn: phiếu MH17 của kế toán (shop POS React); phiếu cũ website chỉ xem (đóng góp)
import { LegacyExisting } from './LegacyStockMax'
import { MaxRequestScreen } from './MaxRequestScreen'

// Thay pos-stock-max-existing.php cho shop chạy POS React: phiếu lập / sửa nháp / gửi duyệt / huỷ nháp ở MH17 "Phiếu đăng ký tồn max
// (shop)" của kế toán (kind existing, chi nhánh = shop của phiên). Kế toán / mua hàng duyệt ở MH17 (duyệt = ghi Tồn max MH16), máy bán
// không có nút duyệt. Shop còn chạy POS cũ vẫn dùng trang cũ + bảng website như trước.
export default function StockMaxExistingPage() {
  return <MaxRequestScreen kind="existing" title="Đăng ký Max cho sản phẩm đã có mã hàng" legacy={<LegacyExisting />} />
}
