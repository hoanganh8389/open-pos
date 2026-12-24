# Truy vet bon tep JS legacy

Run the probe with Node 24 and a browser HAR captured on a disposable site.

```powershell
node tools/trace-legacy-scripts.mjs capture.har /wp-content/plugins/tgs_pos/
node --test tools/trace-legacy-scripts.test.mjs
```

Capture each applicable flow from initial navigation with the browser cache disabled. Include the narrow-screen POS, camera scanning, lot selection, gift selection and old admin screens that remain enabled. Export a sanitized HAR and keep it outside Git. The probe reports only the status counts for the four exact POS script paths. A successful response confirms retrieval. No matching request is evidence for that capture only.

| File | Evidence to cross-check |
|---|---|
| ajax.js | Binds .pos_add_ro_cart and calls tmd_ajax_url. Current tracked PHP has no matching terminated asset path. |
| gift-product-functions.js | File header identifies a method fragment for pos-tailwind.js. The current literal match in pos-mobile-flow.js is a comment. |
| tgs-barcode-scanner.js | dbcf87ad loaded it directly in templates/front/pos-layout-tailwind.php. The sibling tgs_shop_management ticket enqueues assets/js/common/tgs-barcode-scanner.js from its own URL. |
| tgs-pos-lot-handler.js | b610de15 enqueued it in include/class-tmdpos-init.php with dependencies jquery and tmdpos-ajax. The current loader no longer matches that filename. |

All four retain UNKNOWN pending representative browser captures and confirmation of external consumers. No legacy assets were removed.

## WordPress sandbox coverage · 18/12/2026

Run `php tests/test-legacy-script-loader.php` from an installed plugin on disposable WordPress. On multisite, WP_BLOG selects the site (default 2). The harness ran five scenarios: POS, Stock Card, Stock Max Existing, Payment Transactions and POS Admin. Each scenario requires a known POS script to be present and checks the four exact script paths in the queue and resolved dependencies. All five passed. The local sibling scanner uses its own plugin URL and differs in SHA-256 from the POS copy. The gift fragment supplies object methods and is not a standalone browser script. External callbacks, inline loaders and browser/device flows still require representative HAR evidence.

## Origin-scoped browser evidence · 18/12/2026

Run the command below on the machine that captured a sanitized HAR. Keep the capture local and share only the aggregate JSON. The origin must match the site under test. Use a fresh capture with cache disabled for each flow and record the flow and device separately.

    node tools/trace-legacy-scripts.mjs capture.har /wp-content/plugins/tgs_pos/ https://pos-sandbox.example

A scoped report requires at least one plugin JavaScript response with status 200 or 304, then reports request statuses for the four exact target paths on that origin. A 404 still proves a request was attempted. A no-match result applies only to that capture. The narrow-shell Playwright run recorded successful gift selection and no matching requests. Real camera, lot selection, external plugin loaders and on-device routes remain pending.

## Lô 22/12

Lô gỡ JS MIGRATE ngày 22/12 không đụng bốn tệp UNKNOWN. test-legacy-script-loader (6/6 trên WP tạm) vẫn chốt bốn đường dẫn không vào hàng đợi script ở năm route POS cũ và trang pos-expiring. e2e:wp (3/3) ghi nhận vỏ React không yêu cầu bốn tệp này và không yêu cầu tệp nào trong lô 14 JS. Vẫn cần HAR camera, chọn lô, plugin ngoài và thiết bị thật như trên.

## Theo dõi sản phẩm · 22/12

Gỡ cụm Pos Expiring (pos-expiring.php, pos-layout-common.php, 3 partial, 12 JS, 3 CSS) không đụng bốn tệp UNKNOWN: ajax.js, gift-product-functions.js, tgs-barcode-scanner.js, tgs-pos-lot-handler.js vẫn ở assets/js và vẫn trong ZIP phát hành. test-legacy-route-parity (PHP CLI) chốt bốn tệp còn nguyên. Đếm mới trên mẫu số 91: 82 REMOVE + 5 MIGRATE + 4 UNKNOWN, còn 9. Vẫn cần HAR camera, chọn lô và plugin ngoài như mục trên trước khi phân loại bốn tệp này.

