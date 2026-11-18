# Chính sách bán hàng theo PHASE-031 (Policy Registry & Rule Contracts) — phần của TGS

Ngày 07/11/2026. Viết cho: đội POS / chính sách của TGS, và nhóm Lõi open-ketoan (phần §5–§6).

Nguồn chuẩn là PHASE-031 trên `main` của `bizcity-open-ketoan`: `docs/phases/PHASE-031-POLICY-REGISTRY-RULE-CONTRACTS/` và ADR-0031. Tài liệu này chỉ ghi phần TGS làm ở plugin và POS để khớp chuẩn đó. **Không sửa mã `bizcity-open-ketoan`**: chủ dự án đang làm W1 ở nhánh `feat/phase-031-w1-registry`.

## 1. Đã làm

| Việc | Ở đâu | Khớp PHASE-031 |
|---|---|---|
| Sổ phiên bản CTKM: mỗi lần nội dung đổi sinh một bản mới, bất biến, có băm `sha256`. Bản cũ đóng đúng giờ bản mới mở (không hở, không chồng). Dừng / xoá chương trình → bản đang mở chuyển `retired`. Lượt dùng và người sửa **không** sinh bản. | `tgs_selling_policy/includes/class-selling-policy-registry.php`, bảng `{base_prefix}global_selling_policy_versions` | D-POL-2, D-POL-4 (đổi = bản mới), T031-REG-1, T031-TR-2 |
| `GET /wp-json/tgs-selling-policy/v1/policies?blog_id=&at=` trả phong bì đúng khuôn `GET /api/v1/policies` (`policyKey, policyId, version, ruleContract, scope, validFrom/To, effectiveFrom/To, contentHash, params`), theo **ngày chứng từ** và phạm vi shop multisite (`apply_to_blog_ids`) | `class-selling-policy-react-api.php` | D-POL-9, 10 §5 |
| `GET …/policies/{id}/versions`, `GET …/rule-contracts` | như trên | màn Phiên bản, bảng Rule Contract |
| `pos-policies` (POS đang dùng) gắn thêm `policyKey / policyVersion / contentHash / ruleContract` của bản đang hiệu lực | như trên | để POS gửi `policyRefs` |
| Hợp đồng POS: `OrderDraft.policyRefs`, `Order.policyRefs`, `OrderLine.policyRef {key, version, line: gift \| discount}`, `Order.policyFindings` (`POL-REF-000`, `POL-REF-001`, `POL-STALE-001`) | `tgs_pos_react/openapi/pos.yaml` | khuôn `bizcity_ledger_intake@1` 1.6.0 dự kiến (D-POL-5) |
| `pos-core`: `policyRefsOf`, `checkPolicyRefs` (phần kiểm tham chiếu của L4b); máy bán gửi `policyRefs` của bản đã dùng | `packages/pos-core/src/promo/policyRefs.ts`, `features/promotions/usePromotions.ts`, `features/checkout/checkout.ts` | Q031-3: offline tự tính, gửi bản đã dùng |
| Golden **T031-RC-1** (mua 2 A tặng 1 B: 1→0, 2→1, 3→1, 4→2, 5→2, 6→3) chạy trên engine POS: **đạt** | `packages/pos-core/src/promo/ruleContract.golden.test.ts` | bộ ca chung của Core và plugin |

**Không làm:** bỏ đường "lưu là có hiệu lực ngay". Người giữ plugin cố ý bỏ quy trình duyệt (chú thích trong `save()`). Vì vậy "phát hành" ở đây = lưu ở trạng thái hoạt động; tính bất biến do sổ phiên bản đảm bảo.

## 2. Ánh xạ loại CTKM → Rule Contract

| Loại `selling_policy_type` | Tên | Rule Contract | Ghi chú |
|---|---|---|---|
| 1 | Giá cố định / đồng giá | `sale.promo.discount@1` | Đề xuất Core thêm `sale.promo.fixed_price@1` nếu cần kiểm riêng |
| 2 | Mua X tặng Y | `sale.promo.buy_x_get_y@1` | Đạt T031-RC-1 |
| 5 | Giảm % / tiền có bậc | `sale.promo.discount@1` | |
| 10 | Voucher / mã giảm giá | `sale.promo.discount@1` | Voucher dùng một lần, một đơn nhiều voucher |
| 4 | Giá theo lô | `custom@1` | Chờ Rule Contract |
| 12 | Luật tuỳ chỉnh | `custom@1` | |
| 13 | Combo gộp | `custom@1` | Đề xuất `sale.promo.bundle@1` |
| 14 | Quà theo tổng đơn | `custom@1` | Đề xuất `sale.promo.gift_by_order_total@1` |
| 15 | Mua bất kỳ tặng món rẻ nhất | `custom@1` | Đề xuất `sale.promo.cheapest_free@1` |

`custom@1`: Core chỉ giữ phong bì; L4b chỉ kiểm hiệu lực, không chạy lại luật (ADR-0031, phần "Mất / chi phí").

## 3. Đề xuất bảng `reasonCode` (Q031-5 / S031-14) — gửi kế toán trưởng

POS **không gửi số tài khoản**: chỉ gửi kết quả (dòng nào là quà, giảm bao nhiêu, theo chính sách nào). Cột "Ghi nhận" là chỗ kế toán chốt, dựa trên các câu đã trả lời ngày 04–05/11.

| Kết quả trên đơn | Rule Contract | `reasonCode` đề xuất | Ghi nhận | Căn cứ đã chốt / cần chốt |
|---|---|---|---|---|
| Dòng bán, có hoặc không giảm giá ngay trên hoá đơn (CTKM, voucher đổi điểm, voucher "tương đương tiền") | `sale.promo.discount@1` | `XBA` (xuất bán tại cửa hàng) | Doanh thu và thuế theo giá **đã giảm**; không dùng TK giảm trừ | A4 (05/11): voucher = chiết khấu |
| Dòng quà kèm mua (mua X tặng Y, quà theo tổng đơn, món rẻ nhất, hộp tặng cùng mã) | `buy_x_get_y@1`, `custom@1` | **`XTA1.4`** — chốt 09/11: làm giống Core | Giá vốn → 64184 (chi phí khuyến mại), **theo giá vốn**; hoá đơn giá 0 | A3 (05/11): mọi quà vào 64184 theo giá vốn. **Lệch:** danh mục Core đặt cờ `costAtSalePrice` cho `XTA1.4` (tính theo **giá bán**); `XQUA` tính theo giá vốn (`docs/nghiep-vu/08-mua-hang.md`). Theo A3 thì dùng `XQUA`, hoặc bỏ cờ `costAtSalePrice` của `XTA1.4`. Ví dụ ở PHASE-031 · 10 §8 đang dùng `XTA1.4` |
| Quà / mẫu biếu không kèm mua | `custom@1` | `XQUA` | Giá vốn → chi phí | Như Core đang dùng |
| CTKM do hãng / NPP tài trợ (khoản mục CTCS) | mọi loại, phạm vi có NCC | thêm `treatment` "phải thu NCC" | Bù trừ chi phí khuyến mại bằng phải thu NCC | A2: CTKM hãng gắn chương trình chiết khấu NCC bên Mua hàng. **Còn treo:** ý "khai nguồn chi phí khi tạo CTKM" |
| Thưởng doanh số NPP | mua hàng | `CKNPP` | Theo PHASE-031 | Bên Mua hàng |
| Voucher giấy 20K / 37K | — (hình thức thanh toán, không phải chính sách) | — | Nợ 3387, cuối tháng kết chuyển | Cấu hình hình thức `VOUCHER` |
| Điểm tích / đổi | chưa có Rule Contract | — | 3387 hay 335 | Q5-KT chờ phòng kế toán |

Mỗi CTKM mang mã **Vụ việc** (A1) để cộng chi phí theo chương trình. Hạn mức tính **theo từng cửa hàng**, vượt ít thì hiện trên báo cáo (F2) → `gift_budget` theo phạm vi shop.

## 4. Khi Core có W2 / W3

1. Core có `GET /api/v1/policies`: POS đổi nguồn danh mục CTKM sang đó. Khuôn đã giống nên POS chỉ đổi URL. Lịch sử bản ở `global_selling_policy_versions` dùng để nạp vào phong bì Registry.
2. Core có `POST /api/v1/policies/evaluate`: máy online gọi endpoint này; máy offline giữ engine `pos-core`. Cả hai cùng chạy bộ `T031-RC-*`.
3. Nội dung CTKM chuyển về `modules/ban-hang` (S030-16). Khi đó `tgs_selling_policy` chỉ còn là màn lập, hoặc ngừng dùng. D-POL-1 không cho giữ hai kho.
4. Module `pos` gửi sự việc kèm `policyRefs` / `policyRef` (intake 1.6.0). Tầng L4b của Core thay phần kiểm `checkPolicyRefs` của POS.

## 5. Dòng giữ chỗ đề nghị (nhóm Lõi / người dùng mở PR vào `CLAIMS.md`)

| Đợt | Việc | Phạm vi | Người nhận | Nhánh | Trạng thái | Từ ngày |
|---|---|---|---|---|---|---|
| PHASE-031 · W3 phần plugin | S031-16 | repo ngoài: `tgs_selling_policy/**`; `tgs_pos_react/**` (không sửa tệp nào trong `bizcity-open-ketoan`) | `<tài khoản GitHub của Hoàng>` (POS TGS) | `policy-registry` (tgs_selling_policy), `policy-refs` (tgs_pos_react) | đang làm | 2026-11-07 |

## 6. Việc còn lại / cần người

| # | Việc | Ai |
|---|---|---|
| 1 | ~~`XQUA` hay `XTA1.4` cho quà kèm mua~~ — chốt 09/11 (Hoàng): làm giống Core, dùng `XTA1.4`. Còn: kế toán trưởng xác nhận cả bảng §3 | kế toán trưởng (S031-14) |
| 2 | Mở PR dòng giữ chỗ §5 | Hoàng / nhóm Lõi |
| 3 | Rule Contract cho loại 13 / 14 / 15 (đang `custom@1`) | đề xuất bậc 4 cho nhóm Lõi |
| 4 | Chạy `tests/test-policy-registry.php` trên LocalWP (site thegioisua phải bật) | Hoàng / đội POS |
