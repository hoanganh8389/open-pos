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
