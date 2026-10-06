# Kế hoạch: máy chủ web đi tới HTsoft qua máy trung chuyển ở công ty (Tailscale)

Lập ngày 05/10/2026. Tài liệu gốc về cách cài: `tailieuduynhatcongty.text` (cùng thư mục).
Tài liệu này là kế hoạch áp dụng cho hệ thống của mình: làm gì, theo thứ tự nào, kiểm ở đâu, lùi lại thế nào.
Không ghi mật khẩu, khoá hay token vào file này.

## 1. Vì sao phải làm

- Từ 04/10/2026, HTsoft chặn kết nối tới cổng SQL 2016 từ máy chủ web `103.20.96.106`. Các IP thử sau đó (`103.20.96.129`, mạng nhà, WARP) cũng bị chặn sau vài phút. Dấu hiệu cho thấy HTsoft tự chặn IP khi số kết nối dồn dập.
- HTsoft đồng ý mở cho **một IP duy nhất**: mạng của phòng kế toán ở công ty.
- Vì vậy mọi kết nối từ máy chủ web tới HTsoft phải đi ra bằng IP đó. Cách làm: một máy Windows ở công ty làm **máy trung chuyển (gateway)**, máy chủ web nối tới nó qua mạng riêng Tailscale.

## 2. Mô hình

```
Cửa hàng (trình duyệt POS)
   │  HTTPS như bình thường
   ▼
Máy chủ web 103.20.96.106  ── Tailscale ──►  Máy Windows ở công ty (gateway)
                                              100.x.x.x:20160
                                                 │  chuyển tiếp TCP
                                                 ▼
                                              HTsoft 125.212.214.146:2016
                                              (chỉ nhận IP mạng công ty)
```

Ba điều cần hiểu đúng:

1. **Máy ở cửa hàng KHÔNG cần cài Tailscale.** POS là trang web chạy trên máy chủ `.106`. Cửa hàng chỉ nói chuyện với `.106`; chỉ có `.106` nói chuyện với HTsoft. Trong mạng Tailscale chỉ cần đúng h