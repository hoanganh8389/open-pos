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
