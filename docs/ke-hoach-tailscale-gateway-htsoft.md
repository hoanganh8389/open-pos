# Kế hoạch: cho server 106 vào HTsoft qua máy Gateway công ty (Tailscale)

Ngày lập: 05/10/2026 — Người làm: Thủy
Tài liệu gốc: `tailieuduynhatcongty.text` (cùng thư mục)

## 1. Bối cảnh

- HTsoft chặn IP của server 106 (`103.20.96.106`), chỉ cho phép IP mạng công ty.
- Giải pháp: 1 máy Windows ở công ty (đã được HTsoft cho phép) làm trạm trung chuyển TCP.
  Server 106 gọi tới máy đó qua mạng riêng Tailscale, máy đó chuyển tiếp sang HTsoft.

```
Trình duyệt shop ──https──► Server 106 (PHP, tgs_htsoft_connector)
                               │  Tailscale (100.x.x.x)
                               ▼
                         Máy Gateway công ty (Windows, portproxy)
                               │  Internet công ty (IP được HTsoft cho phép)
                               ▼
                         SQL Server HTsoft
```

## 2. Ba điều cần chốt trước khi làm

1. **Máy các chị ở shop KHÔNG cần cài Tailscale.** Shop chỉ mở trình duyệt vào web trên 106;
   chỉ có PHP trên 106 mới mở kết nối SQL tới HTsoft. Mạng Tailscale chỉ cần **2 máy**:
   server 106 và máy Gateway. (Chỉ thêm máy khác khi cần Gateway dự phòng.)
2. **Có 2 máy chủ HTsoft, IP khác nhau** → cần 2 đường chuyển tiếp, và HTsoft phải mở IP công ty cho CẢ HAI:

   | Dùng cho | Tên miền | IP : cổng | Cổng trên Gateway |
   |---|---|---|---|
   | DB vận hành (`db`) | bizmantgs.htsoft.vn | 125.212.214.146 : 2016 | 20160 |
   | DB VAT kê khai (`db_vat`) | btvietnamvat.htsoft.vn | 171.244.52.179 : 2016 | 20161 |

3. **Một mạng Tailscale duy nhất.** Server 106 và máy Gateway phải đăng nhập CÙNG tài khoản
   `thuy.nguyenvan2000hn@gmail.com`. Nếu 106 đang đăng nhập bằng email anh Hoàng Anh thì phải
   đăng xuất rồi đăng nhập lại (bước B2).

## 3. Thông số triển khai (điền dần khi làm)

| Mục | Giá trị |
|---|---|
| Tài khoản Tailscale | thuy.nguyenvan2000hn@gmail.com |
| Tên máy Gateway | ............ |
| IP Tailscale máy Gateway | 100.__.__.__ |
| IP Tailscale server 106 | 100.__.__.__ |
| IP công cộng mạng công ty (gửi HTsoft) | ............ |

## 4. Các bước

### Phần A — Máy Gateway (Windows, tạm thời là máy Thủy)

Mọi lệnh chạy trong PowerShell **Run as Administrator**.

**A1. Cài Tailscale** — tải ở https://tailscale.com/download/windows, đăng nhập đúng tài khoản ở mục 3.

**A2. Cho Tailscale chạy cả khi chưa đăng nhập Windows + lấy IP**
```powershell
tailscale up --unattended
tailscale ip -4
hostname
```
Ghi IP `100.x.x.x` vào bảng mục 3.

**A3. Tạo 2 đường chuyển tiếp**
```powershell
netsh interface portproxy add v4tov4 listenaddress=0.0.0.0 listenport=20160 connectaddress=125.212.214.146 connectport=2016
netsh interface portproxy add v4tov4 listenaddress=0.0.0.0 listenport=20161 connectaddress=171.244.52.179 connectport=2016
netsh interface portproxy show all
```
Dùng `0.0.0.0` (khác tài liệu gốc) vì nếu ghim vào IP Tailscale thì sau khi khởi động lại máy,
portproxy lên trước Tailscale và không nghe được. An toàn vẫn do tường lửa ở A4 đảm bảo.

**A4. Mở tường lửa CHỈ cho mạng Tailscale**
```powershell
New-NetFirewallRule -DisplayName "HTSoft via Tailscale" -Direction Inbound -Protocol TCP -LocalPort 20160,20161 -RemoteAddress 100.64.0.0/10 -Action Allow
```
Sau khi có IP Tailscale của 106 (bước B3), siết lại chỉ cho đúng 106:
```powershell
Set-NetFirewallRule -DisplayName "HTSoft via Tailscale" -RemoteAddress <IP_TAILSCALE_106>
```

**A5. Giữ máy luôn thức**
```powershell
powercfg /change standby-timeout-ac 0
powercfg /change hibernate-timeout-ac 0
Set-Service iphlpsvc -StartupType Automatic
```

**A6. Lấy IP công cộng của mạng công ty để gửi HTsoft**
```powershell
(Invoke-WebRequest -UseBasicParsing https://api.ipify.org).Content
```
Hỏi nhà mạng/IT: IP này phải là **IP tĩnh**. Nếu IP động, mỗi lần đổi IP là mất kết nối HTsoft.

**A7. Kiểm tra Gateway → HTsoft** (chỉ True sau khi HTsoft mở; đừng chạy lặp nhiều lần)
```powershell
Test-NetConnection 125.212.214.146 -Port 2016
Test-NetConnection 171.244.52.179 -Port 2016
```

### Phần B — Server 106 (Terminal aaPanel, quyền root)

**B1. Xem đã cài Tailscale chưa, đang ở tài khoản nào**
```bash
tailscale status
```
- Báo `command not found` → cài: `curl -fsSL https://tailscale.com/install.sh | sh`
- Đã có và thấy email/máy của anh Hoàng Anh → sang B2 để chuyển tài khoản.

**B2. Đưa 106 vào đúng mạng**
```bash
tailscale logout            # chỉ khi đang ở tài khoản khác
tailscale up --accept-dns=false
```
Mở đường dẫn hiện ra, đăng nhập `thuy.nguyenvan2000hn@gmail.com`.
`--accept-dns=false` để Tailscale không đụng vào DNS của server đang chạy thật.

**B3. Lấy IP và kiểm tra thấy nhau**
```bash
tailscale ip -4
tailscale status
tailscale ping <IP_TAILSCALE_GATEWAY>
```
`tailscale ping` nên báo `via <ip>:<port>` (đi thẳng). Nếu báo `via DERP(...)` thì vẫn chạy nhưng chậm hơn.

**B4. Kiểm tra 106 → Gateway**
```bash
nc -vz -w 8 <IP_TAILSCALE_GATEWAY> 20160
nc -vz -w 8 <IP_TAILSCALE_GATEWAY> 20161
```
Cần thấy `succeeded!`.

### Phần C — Trang quản trị Tailscale (console.tailscale.com/admin/machines)

**C1.** Thấy đủ 2 máy (106 và Gateway), đều "Connected".
**C2.** Với TỪNG máy: bấm `...` → **Disable key expiry**. Không làm thì khoảng 180 ngày sau máy tự rớt khỏi mạng.
**C3.** Đặt tên máy cho dễ nhận: `vps-106`, `gateway-congty`.

### Phần D — Đổi cấu hình trên 106 (CHỈ làm khi A7 đã True)

File: `wp-content/plugins/tgs_htsoft_connector/config.php` trên 106. Sao lưu trước:
```bash
cp config.php config.php.bak-truoc-tailscale
```
Chỉ sửa 2 dòng `server`, giữ nguyên database/username/password:
```php
'db'     => [ 'server' => '<IP_TAILSCALE_GATEWAY>,20160', ... ],
'db_vat' => [ 'server' => '<IP_TAILSCALE_GATEWAY>,20161', ... ],
```
Không cần sửa mã: kết nối đã bật `TrustServerCertificate`, nên đổi tên miền sang IP không lỗi chứng chỉ.

Lưu ý: connector ghi nhớ "HTsoft đang không kết nối được" trong 5 phút. Nếu thử xong vẫn báo lỗi cũ, chờ 5 phút rồi thử lại.

### Phần E — Nghiệm thu

1. Trang "Nguồn dữ liệu module" / màn kéo danh mục HTsoft: kéo thử 1 danh mục → có dữ liệu.
2. POS: tìm 1 mã hàng, xem tồn/giá HTsoft.
3. Bán thử 1 đơn ở shop đang BẬT đẩy → phiếu có mã HTsoft (không còn mã BT).
4. Gửi thuế 1 đơn → đẩy VAT sang DB kê khai thành công (kiểm tra đường 20161).

### Phần F — Quay lại như cũ

Trên 106: `cp config.php.bak-truoc-tailscale config.php`.
Gỡ Gateway:
```powershell
netsh interface portproxy delete v4tov4 listenaddress=0.0.0.0 listenport=20160
netsh interface portproxy delete v4tov4 listenaddress=0.0.0.0 listenport=20161
Remove-NetFirewallRule -DisplayName "HTSoft via Tailscale"
```

## 5. Khi chuyển Gateway từ máy Thủy sang máy chính phòng kế toán

Làm lại Phần A trên máy mới (cùng tài khoản Tailscale), kiểm tra B4 với IP mới, rồi đổi IP trong
2 dòng `server` ở Phần D. Sau đó gỡ portproxy trên máy Thủy (Phần F).

## 6. Rủi ro cần biết

| Rủi ro | Hậu quả | Cách giảm |
|---|---|---|
| Máy Gateway tắt / ngủ / mất mạng | Toàn bộ shop mất đồng bộ HTsoft (đơn ra mã BT, đẩy lại sau) | A5; dùng máy cắm điện cố định; về sau thêm Gateway thứ 2 |
| IP công ty là IP động | HTsoft chặn lại khi IP đổi | Xin IP tĩnh |
| Hết hạn khóa Tailscale | Rớt mạng sau ~180 ngày | C2 |
| HTsoft chỉ mở 1 trong 2 máy chủ | Bán hàng chạy nhưng đẩy VAT kê khai lỗi (hoặc ngược lại) | Nhắc HTsoft mở cả 2 IP ở mục 2 |

## 7. Tiến độ

- [ ] A1–A6 máy Gateway
- [ ] B1–B4 server 106
- [ ] C1–C3 trang quản trị
- [ ] Gửi IP công cộng công ty cho HTsoft, nhắc mở cả 2 máy chủ
- [ ] A7 True cả 2 (chờ HTsoft)
- [ ] D đổi cấu hình
- [ ] E nghiệm thu
