# PHÂN TÍCH DATABASE SCHEMA - TGS SHOP MANAGEMENT

> **Nguồn:** `tgs_shop_management/database/class-tgs-database.php`  
> **DB Version:** 1.1.28  
> **Ngày phân tích:** 2026-07-01

---

## TẬP HỢP BẢNG THEO LOẠI

### 1. BẢNG GLOBAL (Dùng chung toàn Multisite - `wp_` không có blog_id prefix)

**Master Data:**
1. `wp_global_product_name` - Catalog sản phẩm toàn hệ thống ⭐
2. `wp_global_product_cat` - Danh mục sản phẩm ⭐
3. `wp_global_product_lots` - Quản lý lot/HSD toàn hệ thống ⭐
4. `wp_global_product_hsd_identifiers` - Mapping SKU + HSD → EAN-13
5. `wp_global_htsoft_stock_convert` - Quy đổi tồn HTSoft
6. `wp_global_milk_under24m` - Danh mục sữa < 24 tháng

**Hệ thống mua hàng:**
7. `wp_global_purchase_policy` - Chính sách mua ⭐
8. `wp_global_purchase_policy_item` - Chi tiết chính sách mua ⭐
9. `wp_global_batch` - Lô hàng nhập ⭐
10. `wp_global_batch_movement` - Lịch sử di chuyển batch ⭐
11. `wp_global_supplier` - Nhà cung cấp ⭐
12. `wp_global_supplier_product` - NCC ↔ SKU
13. `wp_global_supplier_payment` - Công nợ NCC

**Hệ thống bán hàng:**
14. `wp_global_selling_policy` - Chính sách bán
15. `wp_global_selling_policy_items` - Chi tiết chính sách bán

**Cấu hình & Gợi ý:**
16. `wp_global_sku_stock_config` - Cấu hình Min/Max tồn theo SKU
17. `wp_global_sku_sell_speed_config` - Cấu hình tốc độ bán
18. `wp_global_reorder_suggestion` - Đề xuất mua/chuyển kho
19. `wp_global_box_manager` - Quản lý thùng hàng

**PO & Delivery:**
20. `wp_global_po_adjustment` - Phiếu PO điều chỉnh
21. `wp_global_po_adjustment_item` - Chi tiết PO
22. `wp_global_delivery_schedule` - Lịch up hàng

**Stock Max Request (Đăng ký tồn max):**
23. `wp_global_stock_max_request` - Phiếu đăng ký sản phẩm mới
24. `wp_global_stock_max_request_item` - Chi tiết sản phẩm
25. `wp_global_stock_max_request_shop` - Danh sách shop tham gia
26. `wp_global_stock_max_request_value` - Giá trị đăng ký của shop
27. `wp_global_stock_max_request_log` - Log thay đổi
28. `wp_global_stock_max_existing_request` - Đăng ký cập nhật SKU có sẵn
29. `wp_global_stock_max_existing_item` - Chi tiết SKU có sẵn
30. `wp_global_stock_max_existing_log` - Log thay đổi

**Phân tích mua hàng:**
31. `wp_global_purchase_analysis_htsoft` - Dữ liệu HTSoft
32. `wp_global_purchase_analysis_layout` - Layout phân tích

**Loyalty & Wallet:**
33. `wp_global_loyalty_policy` - Chính sách tích điểm
34. `wp_global_loyalty_log` - Log tích điểm
35. `wp_wallet` - Ví điện tử
36. `wp_wallet_log` - Log giao dịch ví

**Email & Zalo:**
37. `wp_global_email_report_log` - Log email báo cáo
38. `wp_global_email_report_recipients` - Người nhận email
39. `wp_zalo_message_queue` - Queue tin nhắn Zalo ZNS
40. `wp_zalo_message_log` - Log Zalo đã gửi
41. `wp_zalo_templates` - Template Zalo

**Tổng: 41 bảng GLOBAL**

---

### 2. BẢNG LOCAL (Theo từng blog - `wp_{blog_id}_`)

**Sản phẩm & Danh mục:**
1. `wp_local_product_name` - Sản phẩm local (legacy) ⭐
2. `wp_local_product_cat` - Danh mục local
3. `wp_local_unified_product` - Liên kết sản phẩm local ↔ global

**Phiếu chính:**
4. `wp_local_ledger` - Phiếu xuất/nhập/bán/mua ⭐⭐⭐
5. `wp_local_ledger_item` - Chi tiết phiếu ⭐⭐⭐
6. `wp_local_ledger_meta` - Metadata phiếu
7. `wp_local_ledger_person` - Khách hàng/NCC local ⭐⭐

**Loyalty:**
8. `wp_local_person_loyalty_logs` - Log tích điểm local

**ZNS & Invoice:**
9. `wp_local_zns_log` - Log Zalo gửi cho khách
10. `wp_local_viettel_invoice` - Hóa đơn Viettel
11. `wp_local_viettel_invoice_log` - Log hóa đơn Viettel

**HTSoft Import:**
12. `wp_local_htsoft_import_log` - Log import hóa đơn HTSoft

**Outbound Scan Check:**
13. `wp_local_outbound_scan_check` - Phiếu kiểm hàng xuất
14. `wp_local_outbound_scan_check_item` - Chi tiết kiểm hàng

**Warehouse Zone:**
15. `wp_local_warehouse_zone` - Khu vực kho

**Doc Tracker:**
16. `wp_local_doc_tracker_discrepancy` - Lệch chứng từ
17. `wp_local_doc_tracker_session` - Session file tạm

**Tổng: 17 bảng LOCAL**

---

### 3. BẢNG TRANSFER (Chuyển hàng nội bộ)

1. `wp_transfer_ledger` - Theo dõi xuất/nhập giữa shop ⭐

**Tổng: 1 bảng TRANSFER**

---

## TỔNG KẾT

- **Tổng số bảng:** 59 bảng
- **Global:** 41 bảng
- **Local:** 17 bảng
- **Transfer:** 1 bảng

---

## ƯU TIÊN ĐỒNG BỘ (Cho POS Sync)

### 🔴 MỨC ĐỘ CAO (PHẢI SYNC)

**1. Transaction Data (Chỉ PUSH Local → Hub):**
- `wp_local_ledger` ⭐⭐⭐ - Phiếu bán hàng/xuất/nhập
- `wp_local_ledger_item` ⭐⭐⭐ - Chi tiết phiếu
- `wp_local_ledger_person` ⭐⭐ - Khách hàng mới

**Lý do:** Dữ liệu phát sinh tại quầy, có tiền thật, phải sync ngay

---

### 🟡 MỨC ĐỘ TRUNG BÌNH (NÊN SYNC)

**2. Master Data (PULL Hub → Local):**
- `wp_global_product_name` ⭐ - Catalog sản phẩm (pull về khi thay đổi)
- `wp_global_product_cat` - Danh mục
- `wp_global_selling_policy` - Chính sách khuyến mãi
- `wp_global_purchase_policy` - Chính sách giá mua

**Lý do:** Cần có data mới để bán hàng, nhưng ít thay đổi

---

### 🟢 MỨC ĐỘ THẤP (SYNC SAU)

**3. Inventory Movement (PUSH Local → Hub):**
- `wp_global_batch_movement` - Di chuyển lô hàng
- `wp_global_product_lots` - Lot/HSD (nếu có)

**4. Config & Lookup:**
- `wp_global_sku_stock_config` - Min/Max tồn
- `wp_global_htsoft_stock_convert` - Quy đổi DVT

**Lý do:** Quan trọng nhưng không cấp bách như bán hàng

---

### ⚪ KHÔNG SYNC (Chỉ xem trên Hub)

**5. Reporting & Analytics:**
- `wp_global_purchase_analysis_*`
- `wp_global_email_report_*`
- `wp_wallet`, `wp_wallet_log`
- `wp_zalo_*`
- `wp_global_po_adjustment`

**Lý do:** Chỉ cần trên Hub, không cần thiết cho POS

---

## ĐỀ XUẤT CHIẾN LƯỢC SYNC

### Phase 1: MVP (70 cửa hàng Phú Thọ)

**PUSH (Local → Hub):**
```
1. wp_local_ledger (local_ledger_type = 0: bán hàng)
2. wp_local_ledger_item
3. wp_local_ledger_person (khách hàng mới)
```

**PULL (Hub → Local):**
```
1. wp_global_product_name (sản phẩm mới/cập nhật giá)
2. wp_global_product_cat (danh mục mới)
3. wp_global_selling_policy (CTKM mới)
```

**Không sync:**
- Inventory movements (Phase 2)
- Lot/HSD tracking (Phase 2)
- Loyalty, Wallet, Email (Phase 3+)

---

### Phase 2: Full Feature (650 cửa hàng)

Thêm sync:
- `wp_global_batch_movement`
- `wp_global_product_lots`
- `wp_transfer_ledger`
- Config tables

---

## KẾT LUẬN

### Bảng cốt lõi cần di chuyển sang plugin mới:

✅ **Ưu tiên di chuyển:**
1. `wp_local_ledger` + `wp_local_ledger_item` - Phiếu chính
2. `wp_local_ledger_person` - Khách hàng
3. `wp_global_product_name` - Sản phẩm
4. `wp_global_product_cat` - Danh mục
5. Schema creation logic từ `class-tgs-database.php`

✅ **Có thể giữ lại ở plugin cũ (tạm thời):**
- Các bảng purchase, batch, supplier (không dùng cho POS bán hàng)
- Loyalty, Wallet (tính năng nâng cao)
- Email, Zalo (marketing)

✅ **Lưu ý:**
- Migration phải IDEMPOTENT (chạy nhiều lần không lỗi)
- Có `is_deleted`, `created_at`, `updated_at` → dễ sync
- Nhiều bảng có JSON meta → linh hoạt mở rộng

---

**Anh xem qua phân tích này và cho em biết:**
1. Có đồng ý ưu tiên sync 3 bảng chính không?
2. Có cần thêm bảng nào vào Phase 1?
3. Có bỏ bảng nào ra không?
