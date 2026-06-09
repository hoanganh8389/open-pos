# POS Variant Identifier Update

## Muc tieu

Cap nhat plugin POS de doc dung mo hinh ma dinh danh moi sau khi luong nhap hang NCC da luu bien the o cap lot.

Muc tieu cua dot nay:

1. Quet ma dinh danh tra ve dung san pham + bien the + ma lo + HSD.
2. Khi tim san pham bang ten/SKU, nhan vien co the chon dung combo bien the truoc khi chon ma.
3. Giao dien cart va receipt hien thi du thong tin de tranh ban nham bien the.
4. Giu nguyen contract checkout cu, dac biet la `lot_barcodes`, de khong lam vo luong ban hang dang on dinh.

## Nguon du lieu chuan

POS phai coi cac bang sau la nguon truth:

1. Global product API/source tu `tgs_shop_management`
2. `wp_global_product_name`
3. `wp_global_product_lots`
4. `wp_global_lot_variant_map`
5. `wp_global_product_variants`

Khong duoc tiep tuc dua vao `wp_global_identify_blocks` cho luong moi, vi bang nay da bi xoa trong migration ngay 20/03/2026.

## Schema va y nghia

### `wp_global_product_lots`

Moi row = 1 ma dinh danh/lot co the quet tai POS.

Cot quan trong:

1. `global_product_lot_id`
2. `global_product_lot_barcode`
3. `local_product_name_id`
4. `local_product_sku`
5. `to_blog_id`
6. `local_product_lot_is_active`
7. `lot_code`
8. `mfg_date`
9. `exp_date`
10. `variant_combo_hash`
11. `identifier_ledger_id`
12. `identifier_blog_id_root`

### `wp_global_lot_variant_map`

Bang map N:N giua lot va bien the.

Muc dich:

1. Hien thi chinh xac bien the cua tung ma.
2. Dung de build `variant_summary` cho cart, lot modal, receipt.

### `wp_global_product_variants`

Bang master cua bien the theo SKU.

Cot quan trong:

1. `variant_id`
2. `local_product_sku`
3. `variant_type`
4. `variant_label`
5. `variant_value`
6. `variant_sort_order`
7. `is_active`

## Luong nghiep vu moi cho POS

### 1. Quet ma dinh danh

1. Scan `global_product_lot_barcode`.
2. Tim lot trong `wp_global_product_lots`.
3. Kiem tra trang thai:
   - `1`: duoc ban
   - `0`: da ban
   - `100`: ma trong chua dinh danh
4. Lay san pham qua global product source theo SKU la uu tien, fallback theo `global_product_name_id`.
5. Join sang `wp_global_lot_variant_map` + `wp_global_product_variants` de lay `variant_info`.
6. Tra ve cho frontend:
   - thong tin san pham
   - thong tin lot
   - `variant_combo_hash`
   - `variant_info[]`
   - `variant_summary`

### 2. Tim san pham bang ten/SKU

1. Search san pham qua global product API/source, kem `blog_id` va `with_stock=1`.
2. Neu san pham co tracking thi lay danh sach combo bien the theo SKU.
3. Neu chi co 1 combo active thi vao thang danh sach ma.
4. Neu co nhieu combo active thi nhan vien chon combo truoc.
5. Sau do moi hien danh sach lot da loc theo `variant_combo_hash`.

### 3. Hien thi trong cart

Cart item phai co them:

1. `variantComboHash`
2. `variantInfo`
3. `variantSummary`

Moi lot trong `lotDetails` nen co:

1. `lot_id`
2. `barcode`
3. `lot_code`
4. `mfg_date`
5. `exp_date`
6. `variant_info`
7. `variant_summary`

Ghi chu quan trong:

1. Khong duoc gop 2 lot khac combo bien the vao cung 1 dong cart chi vi cung `productId`.
2. Key gop dong cart phai tinh them `variantComboHash`.

### 4. Hien thi tren receipt

Receipt can hien:

1. Ten san pham
2. Bien the tong quan cua dong
3. Tung ma: barcode + ma lo + HSD
4. Neu can, bien the chi tiet cua tung ma

## Contract AJAX cho POS

### `tgs_pos_search_by_lot_barcode`

Response moi can giu cac field cu va bo sung:

```json
{
  "tgs_product_id": 123,
  "product_name": "Sua Meiji",
  "sku": "MEIJI-01",
  "barcode_main": "123456789",
  "lot_id": 999,
  "lot_barcode": "TGS-ABC123",
  "lot_code": "LOT2026-A1",
  "mfg_date": "15/03/2026",
  "exp_date": "15/06/2026",
  "variant_combo_hash": "abc123",
  "variant_info": [
    {
      "variant_id": 3,
      "variant_label": "Kich co",
      "variant_value": "800g",
      "variant_type": "size"
    }
  ],
  "variant_summary": "Kich co: 800g | Huong vi: Vani"
}
```

Error code can phan biet ro:

1. `lot_not_found`
2. `lot_sold`
3. `lot_blank`
4. `lot_inactive`

### `tgs_pos_get_product_variant_combos`

Endpoint moi cho luong chon san pham.

Response de xuat:

```json
{
  "product_id": 123,
  "product_sku": "MEIJI-01",
  "combos": [
    {
      "variant_combo_hash": "abc123",
      "variant_info": [
        {
          "variant_id": 3,
          "variant_label": "Kich co",
          "variant_value": "800g",
          "variant_type": "size"
        }
      ],
      "variant_summary": "Kich co: 800g | Huong vi: Vani",
      "available_count": 12,
      "sold_count": 2,
      "sample_exp_date": "15/06/2026",
      "sample_lot_code": "LOT2026-A1"
    }
  ]
}
```

### `tgs_pos_get_product_lots`

Response giu nguyen fields cu va them:

1. `variant_combo_hash`
2. `variant_info`
3. `variant_summary`

Input moi cho phep them:

1. `variant_combo_hash`
2. `lot_code`
3. `exp_date`
4. `search`

## File du kien thay doi

### Backend

1. `functions/ajax/class-tgs-pos-ajax-product.php`

### Frontend

1. `assets/js/pos-tailwind.js`
2. `assets/js/pos-barcode.js`
3. `assets/js/pos-category.js`
4. `assets/js/pos-cart.js`
5. `assets/js/pos-receipt-template.js`
6. `templates/front/pos-layout-tailwind.php`
7. `templates/front/partials/pos-receipt-template.php`

### Kiem tra tuong thich

1. `functions/ajax/class-tgs-pos-ajax-order.php`
2. `assets/js/pos-order.js`

## Nguyen tac trien khai

1. Response moi chi them field, khong doi ten field cu.
2. Checkout van gui `lot_barcodes` nhu hien tai.
3. Luong ban hang da on dinh khong bi sua nghiep vu neu khong can thiet.
4. Cart phai tach dong theo `productId + variantComboHash` de tranh tron bien the.
5. Neu san pham tracking chi co 1 combo active thi giu flow nhanh nhat co the.

## Checklist kiem thu

1. Quet ma active co bien the.
2. Quet ma active khong co bien the.
3. Quet ma da ban.
4. Quet ma trong chua dinh danh.
5. Tim san pham co 1 combo active.
6. Tim san pham co nhieu combo active.
7. Chon lot sau khi filter combo.
8. In receipt va kiem tra bien the + HSD + ma lo.
9. Multi-tab khong duoc cho phep trung 1 ma tren 2 hoa don.
10. Gift lots khong duoc vo khi response lot them field moi.
