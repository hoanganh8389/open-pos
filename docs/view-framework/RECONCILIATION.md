# Đối soát POS-18 bằng dữ liệu xuất

Chạy trên Node 24.

```powershell
node tools/reconcile-pos.mjs <pos.json> <accounting.json>
node --test tools/reconcile-pos.test.mjs
```

Chuẩn hóa hai tệp xuất **độc lập** về cùng tập tenant, khoảng thời gian và phiên bản chứng từ. Phía kế toán lấy dòng chứng từ đã ghi vào sổ và biến động tồn tương ứng. Phía POS lấy dữ liệu mong đợi từ giao dịch nguồn. Một đối tượng ứng với một phiên bản theo bộ khóa tenant, docRef, version. Giữ nguyên các bản ghi chứng từ trùng trong tệp để công cụ phát hiện lỗi replay. Một chứng từ đảo có tham chiếu riêng và số có dấu theo quy ước đối soát thống nhất.

Ví dụ dữ liệu tổng hợp, dùng được cho mỗi phía.

```json
[
  {
    "tenant": "TEST",
    "docRef": "pos.sale:0001",
    "version": 1,
    "branch": "TEST02",
    "warehouse": "WH02",
    "status": "posted",
    "gross": 1000,
    "discount": 100,
    "tax": 90,
    "total": 990,
    "paid": 500,
    "debt": 490,
    "inventory": [{"itemId": "TEST001", "deltaMilliUnits": -1000}]
  }
]
```

Các trường tiền là số nguyên VND. Biến động tồn là số nguyên theo phần nghìn của **cùng đơn vị cơ sở** và dùng mã định danh mặt hàng đã ánh xạ. Chuẩn hóa trạng thái theo ý nghĩa thực tế trước khi so sánh. Nếu có nhiều kho trong cùng chứng từ thì cần kiểm tra riêng theo kho trước khi dùng công cụ này, vì schema hiện mô hình hóa một kho trên một chứng từ. Báo cáo chỉ chứa chỉ số dòng, tên trường và loại khác biệt. Mã thoát 0 khi khớp, 1 khi có khác biệt, 2 khi dữ liệu thiếu hoặc sai kiểu. Giữ tệp xuất thực tế ngoài Git.

Việc khớp dữ liệu chứng minh hai tập chứng từ đã cung cấp nhất quán với nhau trong phạm vi trên. Vẫn cần thử mất phản hồi, quyền, dữ liệu nhiều kho, đối chiếu từng phương thức thanh toán và tái hiện retry trên staging được phép ghi để nghiệm thu POS-18.

## Đơn bán dự phòng từ phiên bản cũ

Chạy trên bản xuất được phép trong sandbox. Công cụ chỉ đọc ba tệp đầu vào và ghi báo cáo JSON ra stdout.

~~~powershell
node tools/reconcile-fallback.mjs legacy-queue.json pos-receipts.json accounting-journal.json
~~~

Từ bản sao dữ liệu trình duyệt, lấy mảng giá trị của khóa fallbackQueue trong bảng kv của IndexedDB tgs-pos. Có thể lược bỏ các trường khác và chỉ giữ draft.id, draft.businessDate, draft.branchCode nếu có, order.id, order.businessDate và order.total. Hai tệp chứng từ lấy độc lập từ POS và sổ kế toán. Mỗi dòng cần orderId gốc của đơn POS, tenant, branch, businessDate theo YYYY-MM-DD và total là số nguyên VND. Phía kế toán cần thêm status. Chỉ chuẩn hóa thành posted khi chứng từ đã ghi sổ. Giữ nguyên các dòng trùng để phát hiện bằng chứng mơ hồ.

Báo cáo dùng chỉ số phần tử bắt đầu từ 0 trong tệp hàng đợi. posted chỉ xuất hiện khi cả hai chứng từ khớp. missing-accounting-evidence nghĩa là bản xuất chưa có chứng từ tương ứng. Kiểm tra phạm vi bản xuất trước khi kết luận về đơn. Công cụ giữ nguyên dữ liệu đầu vào và hàng đợi trình duyệt. Mã thoát 0 khi tất cả đã ghi sổ, 1 khi còn dòng cần xem, 2 khi đầu vào sai. Giữ ba tệp và báo cáo thực tế ngoài Git.

## Diễn tập Playwright · 21/12/2026

Ca bán dự phòng lấy hàng đợi từ IndexedDB, phiếu từ yêu cầu ghi sang WordPress giả lập đã được chấp nhận, và sổ từ phản hồi gửi bù thành công của API kế toán giả lập. Kiểm báo cáo thiếu sổ khi chưa gửi, rồi ghi sổ sau gửi cùng khóa. Dùng E2E_PORT=5194 và E2E_WP_PORT=5195 khi hai cổng mặc định đang được dùng. Diễn tập dùng dữ liệu giả lập. POS-18 vẫn cần ba bản xuất thực tế độc lập và phiên thử được phép ghi trên staging.
