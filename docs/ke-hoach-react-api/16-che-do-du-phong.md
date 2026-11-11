# 16. Lưu dữ liệu hai nơi và chế độ dự phòng (chốt 30/10/2026)

**Quyết định:** phần mềm kế toán (PG) là nguồn duy nhất của danh mục, giá, barcode, tồn, lô / HSD (D13 = K) và của đơn bán (D1). WordPress (MySQL, `local_ledger*`) giữ **bản sao đầy đủ** để khi kế toán hỏng / lỗi thì cửa hàng **vẫn bán được**.

## 1. Nguyên tắc: tại mỗi thời điểm chỉ một nơi được ghi

| Lúc | Nơi ghi | WP làm gì |
|---|---|---|
| Bình thường | **Chỉ PG** | Nhận bản sao một chiều PG → WP (D17 mở rộng, §2). Danh mục ở WP **chỉ đọc** |
| Kế toán hỏng | Máy bán (hàng đợi IndexedDB) + WP (endpoint dự phòng, §3) | Ghi tạm đơn dự phòng vào `local_ledger` bằng **đúng khoá** bản sao sẽ dùng sau này |
| Kế toán sống lại | PG nhận lại đơn dự phòng (phát lại, §4) | Bản sao ghi đè đúng các dòng tạm |

Không bao giờ để hai bên cùng là nơi ghi chính của cùng một loại dữ liệu. Trong lúc kế toán hỏng **không ai sửa được danh mục / giá** (nơi sửa duy nhất là kế toán), nên dữ liệu gốc không thể xung đột; chỉ tồn có thể lệch, xử lý bằng cờ `oversold` (Q19).

## 2. Lúc bình thường: bản sao PG → WP

```
Kế toán (PG) — nguồn duy nhất
 ├─ Danh mục, giá, barcode, lô / HSD, ĐVT ──(feed + báo "danh mục đổi")──► WP: bảng sản phẩm, bảng giá, lô (CHỈ ĐỌC)
 ├─ Đơn bán, hoàn, thu chi, bill Z       ──(bản sao D17, job ledger.mirror)──► WP: local_ledger
 └─ Phiếu kho: nhập mua, trả NCC, chuyển kho, điều chỉnh, kiểm kê ──(bản sao)──► WP: local_ledger
Máy bán ── gọi API kế toán; cache danh mục, định nghĩa KM, giỏ, hàng đợi đơn trong IndexedDB
```

So với D17 ban đầu, thêm:

1. **Bản sao gồm cả phiếu kho**, không chỉ phiếu bán. `tgs_shop_management` tính tồn từ `local_ledger`; tồn nay phát sinh ở kế toán, thiếu phiếu kho thì tồn ở WP sai dần. Có đủ thì WP luôn có tồn gần đúng (trễ vài giây) — chính là tồn dùng khi dự phòng.
2. **Bản sao danh mục:** WP kéo `catalog/feed/products`, `feed/prices`, `feed/meta` theo con trỏ, chạy khi kế toán báo `catalog-changed` và tự kéo mỗi 5 phút phòng lỡ. Ghi đè theo SKU vào bảng sản phẩm / bảng giá / lô của WP. **Điều kiện:** bên kế toán sửa lỗi con trỏ `feed` ([15](15-doi-chieu-du-lieu-ke-toan.md) §5).
3. **Danh mục ở WP chỉ đọc:** các màn sửa sản phẩm, giá, lô ở WP tắt hoặc chuyển sang kế toán (mở rộng hàng rào ghi ở [08](08-tich-hop-wordpress-va-cache.md) §6). Không thì có người sửa ở WP, lần đồng bộ sau bị ghi đè hoặc hai bên lệch mà không ai biết.
4. **Bản sao cập nhật tại chỗ:** ghi đè theo `local_ledger_source_id = 'pg:<uuid>'` và **giữ nguyên `local_ledger_id`** (UPDATE, không xoá rồi thêm). Plugin hoá đơn Viettel gắn hoá đơn với `sale_ledger_id`; đổi id là mất liên kết hoá đơn (§5).

## 3. Chế độ dự phòng

### 3.1 Bật / tắt

- **Tự bật** trên từng máy khi API kế toán lỗi liên tiếp (3 lần hoặc quá 30 giây không trả lời). Màn hình hiện dải **"Đang bán chế độ dự phòng"**.
- **Tự tắt** khi API khoẻ lại (kiểm `/api/v1/system/health` định kỳ), rồi phát lại hàng đợi (§4).
- Quản lý có nút bật / tắt tay (ví dụ biết trước kế toán bảo trì).

### 3.2 Được làm gì

| Việc | Khi dự phòng |
|---|---|
| Bán hàng, thu tiền mặt / chuyển khoản | ✅ |
| QR VietinBank | Theo plugin `thanh-toan-chuyen-khoan` ở WP nếu còn chạy (Q2) |
| Hoàn hàng, đổi trả | ❌ chờ kế toán sống lại |
| Chuyển kho, nhập mua, điều chỉnh, kiểm kê | ❌ chờ kế toán sống lại |
| Hoá đơn điện tử | ✅ phát hành **trong ngày** qua plugin Viettel ở WP (§5) |
| Thêm / sửa khách | Chỉ ghi kèm đơn (`buyer_snapshot`); hồ sơ khách tạo khi phát lại |

Càng nhiều loại phiếu ghi tạm thì càng khó khớp lại, nên chỉ giữ những gì không thể dừng.

### 3.3 Đọc dữ liệu ở đâu

| Dữ liệu | Nguồn khi dự phòng |
|---|---|
| Danh mục, giá, định nghĩa KM | Cache IndexedDB trên máy (D5, D14). Máy mới chưa có cache → lấy từ WP |
| Tồn | WP (`local_ledger`, nhờ bản sao có đủ phiếu kho) |
| Số phiếu (mã bill) | Giữ nguyên cơ chế mã bill hiện có, không đổi cho chế độ dự phòng (quyết định 30/10) |

### 3.4 Ghi đơn ở đâu

Mỗi đơn dự phòng (id = UUID v7 do máy sinh, như mọi đơn) ghi **hai nơi**, để một nơi hỏng vẫn còn nơi kia:

1. **Hàng đợi trên máy** (IndexedDB) — đã thiết kế cho offline (D5, [07](07-frontend-react.md) §3).
2. **Endpoint dự phòng ở WP:** `POST /wp-json/tgs-pos/v1/fallback-orders` (cùng chữ ký HMAC / JWT như endpoint bản sao). WP ghi ngay vào `local_ledger` theo đúng định dạng bản sao, **khoá `local_ledger_source_id = 'pg:<uuid>'`**, gắn cờ `fallback = 1` (chờ phát lại). Nhờ vậy đơn hiện ngay trong báo cáo WP, tồn WP trừ ngay, và hoá đơn điện tử phát hành được (§5).

Endpoint dự phòng nhận lại cùng một đơn nhiều lần thì ghi đè đúng dòng đó (khoá `pg:<uuid>`), không sinh dòng trùng.

## 4. Kế toán sống lại: phát lại và khớp

1. Mỗi máy gửi hàng đợi lên `POST /pos/orders` với `offlineCreatedAt` và `fallback: { einvoice? }` (số hoá đơn đã phát hành nếu có). Id đơn không đổi → **gửi lại bao nhiêu lần cũng không trùng** (idempotency theo id đơn, đã có test).
2. Kế toán **luôn nhận** đơn dự phòng: thiếu tồn → cho âm, cờ `oversold`; lệch giá / KM → cờ `promo_mismatch`; quản lý xử lý ở màn giải trình (Q19).
3. Đơn WP đã nhận qua endpoint dự phòng mà không máy nào phát lại (máy hỏng, mất IndexedDB): job `fallback.replay` phía WP đẩy nốt lên PG, cùng hợp đồng.
4. Bản sao D17 ghi đè các dòng `pg:<uuid>` bằng bản chính thức (giữ `local_ledger_id`), bỏ cờ `fallback`.
5. Đối soát đêm (`ledger.reconcile`) so số đơn, tiền, tồn hai bên; còn dòng `fallback = 1` quá 24 giờ thì báo.

## 5. Hoá đơn điện tử: phải gửi trong ngày

**Cách làm:** chỉ **một** nơi phát hành hoá đơn trong mọi chế độ — plugin `tgs-viettel-invoice` ở WP (đúng phương án A của Q3). Chỉ khác chỗ kích hoạt:

| Lúc | Ai kích hoạt phát hành |
|---|---|
| Bình thường | Job `einvoice.issue` của module `pos`, gọi endpoint plugin **sau khi** bản sao của đơn đã ghi xong |
| Dự phòng | Endpoint dự phòng của WP, ngay sau khi ghi dòng `local_ledger` tạm |

**Vì sao không phát hành trùng khi kế toán sống lại:**
- Plugin gắn hoá đơn với `sale_ledger_id` (id dòng `local_ledger`) và chặn phát hành lại khi dòng đó đã có hoá đơn `issued` / `done`.
- Bản sao ghi đè tại chỗ, giữ nguyên `local_ledger_id` (§2 ý 4) → dòng chính thức vẫn mang hoá đơn đã phát hành.
- Đơn phát lại mang `fallback.einvoice` → module `pos` ghi nhận số hoá đơn, **không** tạo job `einvoice.issue`.
- Thêm một lớp an toàn: `issue_transaction_uuid` gửi Viettel đặt theo id đơn (UUID), nên dù có gọi phát hành hai lần, phía Viettel vẫn nhận ra cùng một giao dịch.

Khi Q3 chuyển sang phát hành từ module `pos` (GĐ7), chế độ dự phòng vẫn dùng plugin; khi đó module `pos` phải kiểm hoá đơn đã có ở WP trước khi phát hành (theo `sale_ledger_id` / transaction uuid).

## 6. Dự phòng kéo dài (qua ngày)

Vẫn cho bán qua đêm — không đóng cửa hàng vì kế toán hỏng. Cảnh báo theo mốc:

| Mốc | Cảnh báo |
|---|---|
| 30 phút | Quản lý shop (trên màn hình + Zalo / Telegram) |
| 4 giờ | Cấp trên + đội kỹ thuật |
| Qua 0h | Bên kế toán + đội kỹ thuật; ghi nhật ký sự cố |

- Hoá đơn điện tử vẫn ra **trong ngày** nhờ §5 — không phụ thuộc kế toán sống lại.
- Chốt ca / bill Z: chốt tạm trên máy (tổng tiền mặt, CK, số đơn theo hàng đợi); khi kế toán sống lại, đối chiếu với chốt ca chính thức.
- Rủi ro chấp nhận: mã bill giữ cơ chế hiện có (không đổi), nếu nguồn cấp mã không với tới được khi dự phòng thì cần xử lý tay.

## 7. Việc cần làm (người phụ trách: đội POS, làm cả phía WP)

| # | Việc | Ở đâu |
|---|---|---|
| 1 | Bản sao danh mục: kéo `feed/*` → bảng sản phẩm / giá / lô của WP | `tgs_shop_management` |
| 2 | Bản sao mở rộng sang phiếu kho; ghi đè tại chỗ giữ `local_ledger_id` | endpoint `ledger-mirror` ([08](08-tich-hop-wordpress-va-cache.md) §3) |
| 3 | Tắt / khoá các màn sửa danh mục, giá, lô ở WP | `tgs_shop_management`, `tgs_pos` |
| 4 | Endpoint `POST /wp-json/tgs-pos/v1/fallback-orders` + kích hoạt phát hành hoá đơn | `tgs_pos` |
| 5 | Job `fallback.replay` phía WP | `tgs_pos` |
| 6 | Client: phát hiện kế toán hỏng, dải "chế độ dự phòng", đọc tồn từ WP, ghi đơn hai nơi, phát lại khi sống lại | `tgs_pos_react` |
| 7 | Module `pos`: nhận `fallback.einvoice`, không phát hành lại | module `pos` (tgs-ketoan) |
| 8 | Đối soát: báo dòng `fallback = 1` quá 24 giờ | `ledger.reconcile` |

**Phụ thuộc bên kế toán:** sửa lỗi con trỏ `feed` ([15](15-doi-chieu-du-lieu-ke-toan.md) §5); nạp giá, barcode, ĐVT quy đổi, lô / HSD; có tồn tức thời tách khỏi bước định khoản ([15](15-doi-chieu-du-lieu-ke-toan.md) §3).
