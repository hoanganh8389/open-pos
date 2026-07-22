# POS Exchange / Return Flow

Version: 1.0  
Date: 2026-07-21  
Scope: `tgs_pos` multisite POS, customer return + exchange flow, ledger consistency, Viettel tax flow

## 1. Muc tieu

Xay dung mot flow `doi tra` trong POS de:

- Nhan vien co the chon khach, chon don ban goc, chon hang can hoan.
- Co the tao mot `don doi moi` trong cung man hinh.
- Tinh ro:
  - tong tien hoan
  - tong tien doi moi
  - chenhlech khach nhan lai hoac can tra them
- Luu du lieu dung theo `ledger / ledger_item` hien tai.
- Day thue dung theo 2 chung tu tach biet:
  - `hoan hang`
  - `ban moi`

## 2. Nguyen tac nghiep vu

Khong gom nghiep vu doi tra thanh 1 chung tu duy nhat.

Phai tach thanh:

1. `Phieu hoan hang` cho don ban goc.
2. `Don ban moi` cho hang doi.
3. `Phieu thu / chi chenh lech` neu co.

Ly do:

- Sach ve ke toan.
- Sach ve doi soat thue.
- De audit.
- De ton kho di theo luong that:
  - hang cu tra ve -> nhap lai
  - hang moi giao ra -> xuat moi

## 3. Quy dinh han hoan

Rule hien tai de xuat:

- Don ban chi duoc hoan trong vong `3 ngay lam viec`.
- Rule nay da ton tai mot phan trong:
  - `tgs_pos/functions/ajax/class-tgs-pos-ajax-return.php`
  - `validate_return_time_window()`

Can ap dung cung mot rule o 2 diem:

1. Khi hien thi danh sach don co the chon.
2. Khi nhan `xac nhan luu`.

Khong chi check tren UI. Backend phai check lai lan cuoi.

## 4. UI de xuat

Button hien tai:

- `Hang ban tra lai`

Behavior:

1. Chi sang len khi da chon `khach hang`.
2. Khi bam, mo `Exchange / Return Modal`.

Layout modal:

- Chia 2 hang tren duoi.
- Cot phai la summary lon.

### 4.1. Khu vuc tren: Hang hoan

Co 1 button:

- `Chon don cua khach`

Button nay mo modal phu de liet ke cac don cua khach:

- ma don
- ngay ban
- tong tien
- trang thai hoan
- han hoan
- trang thai:
  - `Con han`
  - `Qua han`
  - `Da hoan het`

Neu qua han:

- disable button chon
- hien badge `Qua han hoan`

Neu chon xong:

- dong modal chon don
- do danh sach `ledger_item` cua don do len table tren

Cot table tren:

- checkbox chon hoan
- ma hang
- ten hang
- so luong da ban
- da hoan
- con duoc hoan
- don gia hoan
- so luong hoan
- thanh tien hoan
- ghi chu / lot neu can

Can ho tro:

- tracking lot
- non-tracking
- gift item

### 4.2. Khu vuc duoi: Hang doi moi

Dung nhu 1 mini POS cart:

- scan barcode
- tim hang
- chon so luong
- ap dung policy / promotion neu duoc phep

Cot table duoi:

- ma hang
- ten hang
- so luong
- don gia
- chiet khau
- thue
- thanh tien
- xoa dong

### 4.3. Cot phai: Tong hop

Phan nay can hien lon, de nhan vien nhin rat nhanh:

- `Tong tien hoan`
- `Tong tien doi moi`
- `Chenh lech`

Message:

- Neu `tong hoan > tong doi`:
  - `Can tra khach: X`
- Neu `tong doi > tong hoan`:
  - `Khach can tra them: X`
- Neu bang nhau:
  - `Doi ngang gia`

Them canh bao policy:

- Neu `tong doi < tong hoan`:
  - canh bao mau do
  - cho phep tiep tuc neu nhan vien co ly do

## 5. Rule mem thay vi ep cung

Quy dinh cong ty hien tai:

- Hang moi nen `bang hoac lon hon` gia tri hang tra.

Thuc te van hanh:

- Nhan vien can giu khach.
- Co truong hop phai tra lai tien.
- Co truong hop lay doanh so cac don khac de bu.

Huong xu ly hop ly:

- Khong ep cung o DB.
- Khong chan cung o backend.
- Chi canh bao manh o UI.
- Neu `tong doi < tong hoan` thi bat buoc:
  - nhap `override_reason`
  - luu `override_by`
  - luu `override_at`

Neu sau nay can chat hon:

- chi role manager moi duoc override
- nhan vien thuong chi duoc tao yeu cau

## 6. Mo hinh chung tu de luu

Mot ca doi tra nen duoc gom logic bang 1 `exchange_group_id`, nhung van sinh ra nhieu chung tu that.

### 6.1. Chung tu 1: Phieu hoan hang

Dung luong san co:

- header `local_ledger_type = TGS_LEDGER_TYPE_CUSTOMER_RETURN = 11`
- item `local_ledger_item_type = TGS_LEDGER_TYPE_RETURN = 3`

Da ton tai service:

- `tgs_pos/functions/class-tgs-pos-return-service.php`

Phieu nay la can cu:

- nhap lai hang
- giam doanh thu
- giam thue cua don goc

### 6.2. Chung tu 2: Don ban moi

Dung luong POS sale hien co:

- sale order header `local_ledger_type = 10`
- export child `local_ledger_type = 2`
- receipt / payment theo thuc te

Don nay la don moi hoan toan, khong sua don cu.

### 6.3. Chung tu 3: Thu / Chi chenh lech

Neu `tong hoan > tong doi`:

- sinh `phieu chi` hoac payment hoan tien cho khach

Neu `tong doi > tong hoan`:

- sinh `phieu thu` hoac receipt thu them

Khong nen tron chenh lech vao chinh phieu hoan.

## 7. Meta lien ket giua cac chung tu

Can co mot `exchange_group_id` de lien ket:

- phieu hoan
- don ban moi
- phieu thu / chi

De xuat luu o `local_ledger_meta`:

- `meta_key = exchange_group_id`
- `meta_value = EX-20260721-XXXXXX`

Them cac meta khac:

- `exchange_mode = return_only | exchange | exchange_with_refund | exchange_collect_more`
- `source_sale_ledger_id`
- `source_sale_code`
- `source_export_ledger_id`
- `replacement_sale_ledger_id`
- `settlement_ledger_id`
- `override_reason`
- `override_by`
- `override_at`

## 8. Ledger item can luu gi

### 8.1. Doi voi item hoan

Moi dong hoan can luu du ro:

- `source_item_id`
- `source_sale_ledger_id`
- `source_export_ledger_id`
- `local_product_name_id`
- `global_product_name_id`
- `local_product_sku`
- `quantity`
- `price`
- `local_ledger_item_tax_amount`
- `list_product_lots`
- `is_tracking`
- `exp_date`
- `local_ledger_item_note`
- `local_ledger_item_meta`

Trong `local_ledger_item_meta` de xuat:

```json
{
  "exchange_group_id": "EX-20260721-ABC123",
  "source_sale_ledger_id": 123,
  "source_export_ledger_id": 456,
  "source_item_id": 789,
  "return_reason": "Khach doi size",
  "unit_return_price_before_tax": 100000,
  "unit_return_tax_amount": 8000,
  "unit_return_price_after_tax": 108000,
  "return_line_amount": 216000,
  "is_exchange_flow": 1
}
```

### 8.2. Doi voi item ban moi

Khong can pha vo luong POS sale hien co.

Chi can bo sung vao meta cua item hoac header:

```json
{
  "exchange_group_id": "EX-20260721-ABC123",
  "exchange_source_sale_ledger_id": 123,
  "is_replacement_sale": 1
}
```

### 8.3. Gift item / policy item

Can giu dung ban chat cua dong:

- hang KM
- item do policy sinh ra
- item co discount dac biet

Khong nen lam phang du lieu.

Can carry qua:

- `local_ledger_item_gift_type`
- `discount_type`
- `discount_value`
- `discount_amount`
- `tax_percent`
- metadata policy dang co

Neu item hoan la gift:

- van duoc hien ro la gift
- rule co cho hoan hay khong la business rule rieng

## 9. Luong thue de xuat

Huong dung:

1. `Phieu hoan hang`
   - day len thue nhu chung tu hoan / dieu chinh cho don cu
   - muc dich: bu lai phan doanh thu + VAT cua don goc

2. `Don ban moi`
   - day nhu hoa don moi binh thuong

Khong sua hoa don cu thanh hoa don doi.
Khong gop `hoan + ban moi` thanh 1 payload thue.

Neu can lien ket audit:

- luu `exchange_group_id` tren bang theo doi Viettel invoice
- luu `source_sale_ledger_id` va `replacement_sale_ledger_id`

## 10. Luong commit backend de xuat

Mot transaction backend:

1. Validate customer.
2. Validate sale order goc thuoc customer do.
3. Validate han hoan.
4. Validate remaining qty cua moi source item.
5. Tinh tong hoan.
6. Tinh tong doi moi.
7. Tinh chenh lech.
8. Tao `exchange_group_id`.
9. Tao phieu hoan.
10. Neu co hang doi moi -> tao sale order moi.
11. Neu co chenh lech -> tao phieu thu / chi.
12. Ghi meta lien ket.
13. Commit transaction.
14. Sau commit moi day thue:
   - hoan truoc
   - ban moi sau

Khong goi API thue trong luc DB transaction chua commit.

## 11. Endpoint de xay dung

De xuat them cac AJAX endpoint moi trong `tgs_pos`:

- `tgs_pos_exchange_list_customer_orders`
  - input: `customer_id`
  - output: danh sach don cua khach + trang thai con han / qua han / da hoan het

- `tgs_pos_exchange_prepare_order`
  - input: `sale_ledger_id`
  - output: danh sach item hoan duoc
  - co the tai su dung phan lon tu `tgs_pos_prepare_return_order`

- `tgs_pos_exchange_commit`
  - input:
    - customer_id
    - source_sale_ledger_id
    - return_items[]
    - replacement_cart[]
    - settlement_method
    - override_reason
  - output:
    - exchange_group_id
    - return_ledger_id
    - replacement_sale_ledger_id
    - settlement_ledger_id
    - totals

## 12. Kien truc service de xuat

### 12.1. Service moi

Them service moi:

- `tgs_pos/functions/class-tgs-pos-exchange-service.php`

Nhiem vu:

- validate exchange flow
- tinh tong
- tao exchange group
- goi return service
- goi sale order service
- tao settlement ledger
- ghi meta lien ket

### 12.2. Khong sua qua nhieu return service cu

`TGS_POS_Return_Service` hien tai da lam tot phan:

- prepare item hoan
- commit phieu hoan
- inventory restore

Nen giu nguyen, chi can:

- cho exchange flow goi lai
- bo sung metadata lien ket

### 12.3. Don doi moi

Tai su dung luong tao sale hien co:

- `class-tgs-pos-order-handler.php`
- hoac luong order AJAX tu POS dang dung

Can them kha nang:

- tao sale tu `replacement_cart`
- danh dau `is_replacement_sale`

## 13. UI state de xuat

Mot state Alpine / JS rieng:

```js
exchangeReturn: {
  showModal: false,
  customerId: 0,
  customerName: '',
  sourceSaleLedgerId: 0,
  sourceSaleCode: '',
  sourceSaleDeadline: '',
  sourceSaleStatus: '',
  returnItems: [],
  replacementItems: [],
  totals: {
    returnAmount: 0,
    replacementAmount: 0,
    deltaAmount: 0
  },
  settlement: {
    mode: 'refund',
    amount: 0
  },
  override: {
    required: false,
    reason: ''
  }
}
```

## 14. Rule tinh tien

### 14.1. Tien hoan

Mac dinh:

- lay theo `don gia thuc ban` cua dong goc
- uu tien `price_after_discount + tax`
- can phu hop voi logic return service hien co

### 14.2. Tien doi moi

Lay theo logic sale POS hien tai:

- gia ban
- chiet khau
- thue
- policy

### 14.3. Chenh lech

`delta = replacementAmount - returnAmount`

- `delta > 0`: khach tra them
- `delta < 0`: shop tra lai khach
- `delta = 0`: ngang gia

## 15. Log / audit

Can log:

- ai tao exchange
- ai override
- don goc nao
- item nao hoan
- item nao doi moi
- chenh lech bao nhieu
- da day thue return chua
- da day thue sale moi chua

Noi log:

- `local_ledger_meta`
- activity log POS
- bang theo doi Viettel invoice

## 16. Huong trien khai de xuat

Phase 1:

- mo khoa button `Hang ban tra lai`
- modal chon don cua khach
- table tren chi lam `return only`
- commit phieu hoan

Phase 2:

- them table duoi `hang doi moi`
- tinh tong / chenh lech
- tao don ban moi
- tao phieu thu / chi

Phase 3:

- lien ket thue return + sale moi
- activity log / bao cao
- role-based override

## 17. Ket luan

Huong nen chon:

- UI la 1 man hinh doi tra de nhan vien thao tac nhanh.
- DB / ledger van la nhieu chung tu tach biet.
- Thue van day theo 2 huong:
  - hoan cua don cu
  - ban moi cua don doi

Day la huong vua hop nghiep vu thuc te, vua giu du lieu sach, vua de mo rong sau nay.
