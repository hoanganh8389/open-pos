# BLUEPRINT: KIẾN TRÚC POS LOCAL-FIRST KẾT NỐI POS HUB MULTISITE

> **Phiên bản:** 2.0 (Cập nhật theo sơ đồ thực tế)  
> **Ngày:** 2026-07-01  
> **Dự án:** TGS POS - Hệ thống 650 cửa hàng

---

## 📋 MỤC LỤC

1. [Tổng quan hệ thống](#1-tổng-quan-hệ-thống)
2. [Kiến trúc tổng thể](#2-kiến-trúc-tổng-thể)
3. [Plugin Structure](#3-plugin-structure)
4. [Database Design](#4-database-design)
5. [API Endpoints](#5-api-endpoints)
6. [Sync Workflow](#6-sync-workflow)
7. [Security](#7-security)
8. [Deployment Plan](#8-deployment-plan)
9. [Câu hỏi cần xác nhận](#9-câu-hỏi-cần-xác-nhận)

---

## 1. TỔNG QUAN HỆ THỐNG

### 1.1. Bối cảnh hiện tại

- **Multisite WordPress:** 650 cửa hàng đang hoạt động
- **Plugin hiện tại:** `tgs_shop_management` (quản lý database, migration)
- **Plugin phụ thuộc:** `tgs_pos`, `tgs-transfer-management`
- **Vấn đề:** Tất cả plugin phụ thuộc vào `tgs_shop_management` kích hoạt trước

### 1.2. Mục tiêu triển khai

**Giai đoạn 1:** 70 cửa hàng Chi nhánh Phú Thọ
- Mỗi cửa hàng: 1 máy tính (4GB RAM)
- Runtime: Docker + Linux (không dùng LocalWP)
- Bán hàng offline-first, đồng bộ khi có mạng

**Giai đoạn 2:** Mở rộng 650 cửa hàng toàn hệ thống

### 1.3. Yêu cầu cốt lõi

✅ **Độc lập plugin:** Không phụ thuộc `tgs_shop_management`  
✅ **Offline-first:** Bán hàng khi mất mạng  
✅ **Sync thông minh:** Chỉ đồng bộ dữ liệu mới/thay đổi  
✅ **Kết nối QR Code:** Quét QR từ Hub để kết nối  
✅ **Docker-ready:** Chạy trong Docker, auto-restart

---

## 2. KIẾN TRÚC TỔNG THỂ

### 2.1. Sơ đồ hệ thống (theo ảnh)

```
┌─────────────────────────────────────────────────────────────────┐
│  POS HUB (SERVER) – WORDPRESS MULTISITE                         │
│                                                                 │
│  ┌───────────────────────────────────────────────────────────┐ │
│  │  Network (Multisite)                                      │ │
│  │  ┌─────────────┐  ┌─────────────┐  ┌─────────────┐       │ │
│  │  │  blog_id    │  │  blog_id    │  │  blog_id    │  ...  │ │
│  │  │    101      │  │    102      │  │    103      │       │ │
│  │  │ Cửa hàng A  │  │ Cửa hàng B  │  │ Cửa hàng C  │       │ │
│  │  └─────────────┘  └─────────────┘  └─────────────┘       │ │
│  └───────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌───────────────────────────────────────────────────────────┐ │
│  │  POS HUB PLUGIN (API HUB)                                 │ │
│  │  ┌───────────┬───────────┬───────────┬───────────┐        │ │
│  │  │ REST API  │ Xác thực &│ Nhận dữ   │ Gửi dữ    │        │ │
│  │  │ Endpoints │ Phân quyền│ liệu      │ liệu      │        │ │
│  │  │           │(Sync Push)│(Sync Pull)│(Sync Pull)│        │ │
│  │  └───────────┴───────────┴───────────┴───────────┘        │ │
│  │  ┌───────────┬───────────┬───────────┬───────────┐        │ │
│  │  │Idempotency│ Queue &   │ Log &     │ Quản lý   │        │ │
│  │  │& Dedup    │ Xử lý hàng│ Giám sát  │ schema    │        │ │
│  │  │           │ loạt      │ sync      │ version   │        │ │
│  │  └───────────┴───────────┴───────────┴───────────┘        │ │
│  └───────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌───────────────────────────────────────────────────────────┐ │
│  │  Cơ sở dữ liệu POS Hub                                    │ │
│  │  ┌──────────────────┐  ┌──────────────────┐              │ │
│  │  │ Dữ liệu theo từng│  │ Dữ liệu tổng hợp │              │ │
│  │  │ blog (Tenant     │  │ (Reporting)      │              │ │
│  │  │ Data)            │  │                  │              │ │
│  │  │vd:wp_101_tgs_    │  │vd:wp_tgs_global_ │              │ │
│  │  │orders            │  │orders            │              │ │
│  │  └──────────────────┘  └──────────────────┘              │ │
│  └───────────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────┘
                              ▲
                              │
                    ┌─────────┴─────────┐
                    │     Internet      │
                    │   🔒 HTTPS        │
                    └─────────┬─────────┘
                              │
              ┌───────────────┴────────────────┐
              │                                │
    1. Local → Hub                  2. Hub → Local
    Push dữ liệu mới               Pull dữ liệu mới
    (JSON API)                     (JSON API)
              │                                │
              └───────────────┬────────────────┘
                              │
                    ┌─────────▼─────────┐
                    │  3. ACK / Trạng   │
                    │  thái (JSON API)  │
                    └─────────┬─────────┘
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  LOCAL POS TẠI CỬA HÀNG (LOCALWP)                              │
│                                                                 │
│  ┌───────────────────────────────────────────────────────────┐ │
│  │  POS GIAO DIỆN (Local UI)                                 │ │
│  │  ┌─────────┬─────────┬─────────┬─────────┬─────────┐     │ │
│  │  │ Bán hàng│ Khách   │ Sản phẩm│ Tồn kho │ Nhập/   │     │ │
│  │  │         │ hàng    │         │         │ Xuất kho│     │ │
│  │  └─────────┴─────────┴─────────┴─────────┴─────────┘     │ │
│  │  ┌─────────┬─────────┬─────────┬─────────────────────┐   │ │
│  │  │ Trả hàng│ Báo cáo │ Chốt ca │ Cấu hình│ Trạng     │   │ │
│  │  │         │         │         │         │ thái sync │   │ │
│  │  └─────────┴─────────┴─────────┴─────────┴───────────┘   │ │
│  └───────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌───────────────────────────────────────────────────────────┐ │
│  │  POS LOCAL PLUGIN                                         │ │
│  │  ┌─────────────┬─────────────┬─────────────┬───────────┐ │ │
│  │  │ Quản lý cấu │ Quản lý thiết│ Sync Worker│ Tạo sự    │ │ │
│  │  │ hình        │ bị          │            │ kiện      │ │ │
│  │  │             │             │            │(Event)    │ │ │
│  │  └─────────────┴─────────────┴─────────────┴───────────┘ │ │
│  │  ┌─────────────┬─────────────┬─────────────┬───────────┐ │ │
│  │  │ Đẩy dữ liệu │ Kéo dữ liệu │ Áp dụng thay│ Xử lý ID &│ │ │
│  │  │ (Push)      │ (Pull)      │ đổi         │ Retry     │ │ │
│  │  └─────────────┴─────────────┴─────────────┴───────────┘ │ │
│  └───────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌───────────────────────────────────────────────────────────┐ │
│  │  CSDL LOCAL (Local Database)                              │ │
│  │  ┌─────────┬────────────┬─────────┬─────────┬──────────┐ │ │
│  │  │ Orders  │Order Items │Customers│Products │Inventory │ │ │
│  │  │         │            │         │Snapshot │Movements │ │ │
│  │  └─────────┴────────────┴─────────┴─────────┴──────────┘ │ │
│  │  ┌─────────┬────────────┬─────────┬─────────────────────┐│ │
│  │  │ Payments│ Sync       │ Sync    │ Sync    │ ID Map & ││ │
│  │  │         │ Outbox     │ Inbox   │ State   │ Log      ││ │
│  │  └─────────┴────────────┴─────────┴─────────┴──────────┘│ │
│  └───────────────────────────────────────────────────────────┘ │
│                                                                 │
│  ┌───────────────────────────────────────────────────────────┐ │
│  │  Thiết bị tại cửa hàng                                    │ │
│  │  ┌──────────┐  ┌──────────────┐  ┌──────────────┐        │ │
│  │  │ Máy POS  │  │ Máy in hóa   │  │ Máy quét mã  │        │ │
│  │  │          │  │ đơn          │  │ vạch         │        │ │
│  │  └──────────┘  └──────────────┘  └──────────────┘        │ │
│  │  ┌──────────┐                                             │ │
│  │  │ Két tiền │  ...                                        │ │
│  │  └──────────┘                                             │ │
│  └───────────────────────────────────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────┘
```

---

