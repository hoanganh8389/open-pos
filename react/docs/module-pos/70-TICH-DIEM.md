# 70 · Tích điểm thành viên — module `loyalty` (NT-BH-020)

Phiếu nghiệm thu: `bizcity-open-ketoan/docs/nghiem-thu/ban-hang/NT-BH-020-pos-tich-diem.md` (đã chốt 15/11/2026).
Mã quyết định: D-TD-n. Mã việc: S-TD-n.

## 1. Hiện trạng (15/11/2026)

| Nơi | Có gì | Thiếu |
|---|---|---|
| Website `tgs_loyalty_points` | Chính sách (bảng `global_loyalty_policy`: 6 loại; 1–4 tích, 5 đổi quà, 6 đổi voucher), hạng + hệ số (option `tgs_loyalty_tiers`), cài đặt; REST `GET /wp-json/tgs-loyalty/v1/pos-program?blog_id=N` (ký HMAC, trả `LoyaltyProgram`) | Sổ điểm: chỉ có một số dư / khách (`wallet.balance`), **không hạn điểm** (`point_expiry_days` lưu nhưng không dùng) |
| Máy bán React | Bộ tính điểm `packages/pos-core/src/loyalty/engine.ts` (khớp PHP 14 chính sách × 400 đơn); luật sổ lô `ledger.ts` (lô có hạn, đổi trừ lô hết hạn sớm nhất trước); hợp đồng `GET /pos/loyalty/program`, `GET /pos/customers/{id}/loyalty`, `GET /pos/loyalty/vouchers/{code}`; đơn mang `loyalty.redeem` | Tất cả chạy dữ liệu giả (`src/mocks/fakeLoyalty.ts`) |
| Kế toán | — | Module sổ điểm |

## 2. Quyết định

| Mã | Quyết định | Lý do |
|---|---|---|
| D-TD-1 | Module mới `modules/loyalty` (schema `mod_loyalty`), không gộp vào `pos` | NT-BH-020 Q2; sổ điểm dùng chung cho kênh bán khác sau này |
| D-TD-2 | **Sổ điểm chỉ thêm** (`entries`): mỗi lần tích / đổi / hết hạn / điều chỉnh / hoàn là một dòng có dấu; dòng dương là **lô** (có `expires_at`); dòng âm mang phân bổ theo lô. Số dư = tổng dòng | Giống luật `ledger.ts` máy bán (đã có test) và luật sổ cái Core |
| D-TD-3 | Khách theo **mã đối tượng** (`partner_code` = `bizcity_read.partners.code`, máy bán: SĐT) | Khung nhìn đối tượng chỉ mở mã ("module lưu partner_code"), như module `pos` |
| D-TD-4 | Chính sách là của website: website **đẩy** `LoyaltyProgram` theo từng cửa hàng sang `POST /api/v1/m/loyalty/program` (Cổng kế toán, khoá API, quyền `catalog:write`) khi lưu chính sách và mỗi giờ; module lưu từng phiên bản | Máy chủ phải tự tính điểm — không nhận chính sách từ máy bán (thu ngân không sửa được luật) |
| D-TD-5 | **Tích điểm theo sự kiện**: subscriber nghe `pos.order.recorded` (đơn hoàn tất, có khách) → tính bằng bộ tính chép từ `pos-core` (hàm thuần, `modules/loyalty/domain`) theo phiên bản chính sách của chi nhánh; chống tích hai lần theo đơn | Hai module không gọi chéo ghi (`ctx.actions.call` chỉ đọc); sự kiện đã có outbox + giao lại |
| D-TD-6 | **Hoàn điểm khi trả hàng**: nghe `pos.return.recorded` → trừ điểm đã tích của đơn theo tỉ lệ tiền trả (làm tròn xuống); không để số dư âm (thiếu thì trừ hết phần còn, ghi chú) | Phiếu NT-BH-020 kiểm 3 |
| D-TD-7 | **Không hạch toán lúc tích** (chốt Q1): module bước 1 không nộp chứng từ. Lúc đổi: quà ra dòng quà 0đ trên chứng từ bán (luật hàng khuyến mãi, như NT-BH-019), voucher là chiết khấu trên chứng từ bán — định khoản do kế toán đặt | Chốt 15/11 |
| D-TD-8 | Máy bán đọc qua module: `GET /api/v1/m/loyalty/program?branch=`, `GET /api/v1/m/loyalty/customers/:id` (quyền `loyalty:read`, vé WP cấp thêm). Điểm "tích đơn này" trên bill vẫn do máy bán tính trước bằng cùng bộ tính (máy chủ tính lại khi nhận sự kiện) | Bill in ngay, không chờ sự kiện |

## 3. Chia bước

| Bước | Việc (S-TD) | Kiểm phiếu |
|---|---|---|
| 1 | S-TD-1 module `loyalty`: bảng `programs`, `entries`; S-TD-2 `POST /program` + website đẩy chính sách (`tgs_pos`); S-TD-3 tích theo đơn, hoàn theo trả; S-TD-4 đọc chính sách / điểm khách cho máy bán; S-TD-5 máy bán React đọc module thật (bỏ giả phần điểm, giữ giả phần đổi) | 1, 3 |
| 2 | Đổi điểm lấy quà / voucher khi bán (`pos` nhận `loyalty.redeem`, kiểm qua action đọc của `loyalty`; trừ điểm theo sự kiện), bảng `vouchers`, dùng voucher ở đơn sau | 2 |
| 3 | Hết hạn (nghe `bizcity.clock.daily`), nạp số dư đầu từ website (một lần, ngày chuyển máy bán React), báo cáo số dư / phát sinh, màn quản trị | 4, 5, 6 |

## 4. Số liệu bước 1 (khớp test)

Chính sách cửa hàng CN01: `TICH10K` (loại 1: 1 điểm / 10.000đ, hạn 365 ngày), `THUONG1TR` (loại 4: đơn từ 1.000.000đ thưởng 20 điểm); hạng: thành viên ×1, bạc (1.000 điểm) ×1,2, vàng (5.000) ×1,5; bật nhân hạng.

| Tình huống | Kết quả |
|---|---|
| Khách mới `0901234567` mua 325.000 | +32 điểm (lô hạn +365 ngày), số dư 32, hạng thành viên |
| Cùng khách mua 1.300.000 | +130 + 20 = 150 điểm, số dư 182 |
| Trả 650.000 của đơn 1.300.000 | −75 điểm (150 × 650.000 / 1.300.000), số dư 107 |
| Gửi lại cùng sự kiện | không thêm dòng |
| Khách lẻ / đơn chờ thanh toán | không tích |

## 5. Bước 3 — hết hạn, nạp số dư cũ, báo cáo (16/11/2026)

| Mã | Quyết định |
|---|---|
| D-TD-12 | **Hết hạn** hằng ngày: subscriber nghe `bizcity.clock.daily` (năng lực `events.clock`), mỗi lô quá hạn còn điểm → một dòng `expire` = −phần còn (luật `expireDue` của `ledger.ts`); khoá theo lô (`ref manual expire:<lô>`) — chạy lại không ghi thêm. Không hạch toán (chốt Q1). |
| D-TD-13 | **Nạp số dư cũ** một lần: website (`tgs_pos`, Cổng kế toán) đẩy theo khách `{mã = SĐT (user_login), tổng đã tích, số dư}` vào `POST /api/v1/m/loyalty/opening` (quyền `catalog:write`, ngày chốt = ngày cửa hàng chuyển máy bán React). Ghi **dòng tích = tổng đã tích** (lô hạn theo ngày giữ điểm dài nhất của chính sách, 0 = không hạn) + **dòng đổi = tổng đã tích − số dư** trừ vào lô đó → giữ đúng số dư và hạng. Mỗi khách một lần (`ref manual opening:<mã>`). |
| D-TD-14 | **Báo cáo** `GET /api/v1/m/loyalty/report?from=&to=`: phát sinh trong kỳ theo cửa hàng × loại (tích, đổi, hết hạn, hoàn, điều chỉnh), số dư cuối kỳ theo hạng (số khách, tổng điểm), danh sách khách (số dư, hạng, tích / đổi trong kỳ). Màn **Điểm thành viên** ở module `loyalty` (chỉ xem, có Hướng dẫn). |

Số liệu bước 3:

| Tình huống | Kết quả |
|---|---|
| Lô 100 điểm tích 10/11/2025 hạn 365 ngày (hết 10/11/2026), đã đổi 30; chạy hằng ngày 16/11/2026 | dòng hết hạn −70, số dư giảm 70; chạy lại không thêm dòng |
| Nạp số dư khách `0912345678`: tổng đã tích 6.000, số dư 4.200, chốt 16/11/2026, chính sách giữ 365 ngày | dòng tích +6.000 (lô hạn 16/11/2027), dòng đổi −1.800 → số dư 4.200, hạng Vàng (≥ 5.000); nạp lại không thêm |
| Báo cáo kỳ chứa các phát sinh trên | tích / đổi / hết hạn theo cửa hàng khớp tổng các dòng sổ; số khách và điểm theo hạng khớp số dư từng khách |
