# Legacy JS batch and PH-3 · 22/12/2026

Branch feat/pos-legacy-js-retire, based on feat/pos-dong-bo-main-vao-dev at 733c68b3. Not pushed. Owner decision 22/12: remove the 14 MIGRATE scripts that have no loader left, keep the 4 UNKNOWN files. Each file needs its own proof.

## Result

The premise that all 14 scripts have no loader holds for only 2 files. The other 12 are still loaded by a live PHP page, so they are kept.

- Removed: assets/js/pos-order-recon.js and assets/js/pos-shift-close.js.
- Kept: 12 scripts, because the "Pos Expiring" page (templates/front/pos-expiring.php) has no React route and still renders partials/pos-layout-common.php.
- Untouched: the 4 UNKNOWN files.
- Comment edit: one stale comment in templates/front/partials/pos-compact-account.php, which no code includes, no longer names the removed script.

Legacy count, denominator 91:
- Before: 64 REMOVE + 23 MIGRATE + 4 UNKNOWN, with 27 remaining.
- After: 66 REMOVE + 21 MIGRATE + 4 UNKNOWN, with 25 remaining (72.5% removed).

## Method per file

- Static: git grep over the repo except docs, covering PHP enqueue/register, wp_add_inline_script, templates, other JS, CSS, JSON and react/dist.
- Dynamic: searched for the global each file exports (TGSOrderRecon, TGSShiftClose, TGSReturnModal and others) and for its handle (tmdpos-*).
- Sibling plugins and themes: ripgrep over wp-content/plugins/* except the tgs_pos and open-ketoan worktrees, plus themes/*. The only hits are documentation in tgs_shop_management/docs. bizcity-platform, open-silk and bizcity-open-ketoan have no hits. In open-ketoan, modules/pos/api/actions/shift-close.js is an unrelated server file.
- Release: build-release.ps1 copies assets/ whole. Test-PosRelease.ps1 verifies the ZIP.
- Git history: 8c358923 removed the last loaders of both retired files: pos-orders.php for order-recon, and pos-layout-tailwind.php plus the shift-close AJAX handler for shift-close.

## Evidence matrix

| File | Classification | Runtime consumer | Replacement | Test evidence | Decision |
|---|---|---|---|---|---|
| assets/js/pos-order-recon.js | REMOVE | None. Its last loader, pos-orders.php, was removed in 8c358923. TGSOrderRecon has no caller. | React OrdersPage (route orders). The HTsoft reconciliation tool was not carried over. | route-parity: no file, no shipped reference. loader test lists it as retired (6/6). e2e:wp: /pos/orders does not request it. | Removed |
| assets/js/pos-shift-close.js | REMOVE | None. Its last loader, pos-layout-tailwind.php, was removed in 8c358923. The only caller is a guarded onclick in pos-compact-account.php, and no code includes that partial. | React ShiftPage (route shift), opened from the PosHeader "Chốt ca cuối ngày" button | route-parity: no file, no shipped reference. loader test lists it as retired. e2e:wp: /pos/shift renders "Két phải có" and does not request it. | Removed |
| assets/js/pos-ui-system.js | MIGRATE | pos-layout-common.php:70, loaded by pos-expiring.php | None for Pos Expiring | route-parity: still loaded by the layout | Keep |
| assets/js/pos-pagination.js | MIGRATE | pos-layout-common.php:71. Pos Expiring does not call TGSPosPagination (it uses its own #tgs-pagination-summary). | None | route-parity | Keep (proposal P2) |
| assets/js/pos-order-detail-modal.js | MIGRATE | pos-layout-common.php:72. Pos Expiring does not call TGSOrderDetailModal. | React orders detail | route-parity | Keep (proposal P2) |
| assets/js/pos-return-modal.js | MIGRATE | pos-layout-common.php:75. Pos Expiring does not call TGSReturnModal. | React returns | route-parity | Keep (proposal P2) |
| assets/js/pos-return-tax-preview.js | MIGRATE | pos-layout-common.php:107. Only pos-return-modal.js calls it. | React einvoice | route-parity | Keep (proposal P2) |
| assets/js/pos-tab-sync.js | MIGRATE | pos-layout-common.php:79. Pos Expiring does not call TGSPosTabSync. Side effects at load time are not yet checked in a browser. | React page tabs | route-parity | Keep (proposal P2) |
| assets/js/pos-table-excel-tools.js | MIGRATE | pos-layout-common.php:76. It auto-enhances tables on the page. | ExcelExportButton (React) | route-parity | Keep |
| assets/js/pos-column-resizer.js | MIGRATE | pos-layout-common.php:77. It auto-enhances tables. | React DataGrid | route-parity | Keep |
| assets/js/pos-smart-grid.js | MIGRATE | pos-layout-common.php:78. pos-ui-components.php marks tables data-pos-smart-grid. | shared/table/DataGrid | route-parity | Keep |
| assets/js/pos-mobile-subpage.js | MIGRATE | pos-layout-common.php:91. It labels cells for the phone layout. | React responsive views | route-parity | Keep |
| assets/js/pos-font-scale.js | MIGRATE | Tmdpos_Init::front_style_script enqueues it on POS slugs, including pos-expiring, whose layout calls wp_head(). /pos/ exits before wp_head, so the React shell never loads it. | None for Pos Expiring | loader test: pos and pos-expiring enqueue it (6/6). route-parity. | Keep |
| assets/js/pos-auto-reload.js | MIGRATE | Same enqueue. Filter tgs_pos_auto_reload_minutes. | None for Pos Expiring (React shell has its own stale-chunk reload, app/staleChunk.ts) | loader test: stock-card, stock-max-existing, vietinbank (6/6) | Keep |
| assets/js/ajax.js | UNKNOWN | See LEGACY-TRACE.md | — | loader test: not enqueued. e2e:wp: not requested. | Keep, untouched |
| assets/js/gift-product-functions.js | UNKNOWN | See LEGACY-TRACE.md | — | same | Keep, untouched |
| assets/js/tgs-barcode-scanner.js | UNKNOWN | See LEGACY-TRACE.md. The sibling plugin enqueues its own copy. | — | same | Keep, untouched |
| assets/js/tgs-pos-lot-handler.js | UNKNOWN | See LEGACY-TRACE.md | — | same | Keep, untouched |
| assets/css/pos-ui-system.css, pos-column-resizer.css, pos-mobile-subpage.css | (shared CSS) | Loaded by pos-layout-common.php | — | route-parity | Keep. No CSS of their own belonged to the 2 removed scripts. |

## Review of the 9 MIGRATE templates (proposals only, nothing deleted)

| File | Runtime consumer | Proposal |
|---|---|---|
| templates/front/pos-expiring.php | The live "Pos Expiring" page, with no React route | P1: build a React "Theo dõi sản phẩm" route on wp_ajax tgs_pos_get_expiring_products and add pos-expiring.php to LEGACY_ROUTES. Then retire the whole cluster in one PR: this file, pos-layout-common.php, dat-ti-le-man.php, pos-ui-components.php, pos-change-password-modal.php, the 12 JS and the 3 CSS. This is the only route to zero for this batch. It is not on the sale path. |
| templates/front/partials/pos-compact-account.php | No include anywhere; only comments mention it. React PosHeader renders from BOOT.header. | P3: REMOVE candidate. It is trivially unused and not on the sale path. Shop-theme CSS uses only its class names. |
| templates/front/partials/pos-compact-menu.php | No runtime include. tests/test-header-menu.php uses it as the golden source for menu parity. | P4: remove after rewriting the test's golden source to a fixture. |
| templates/front/partials/pos-theme-accent.php | include_once in TGS_POS_React_Shell::legacy_chrome and pos-layout-common | Reclassify to KEEP: it is in active service in the React shell. |
| templates/front/partials/pos-qr-modal.php | Required by TGS_POS_Qr_Frontend on PHP POS pages, including pos-expiring | Keep until P1 |
| templates/front/partials/pos-ui-components.php, dat-ti-le-man.php, pos-change-password-modal.php | Included by pos-layout-common (Pos Expiring) | Keep until P1 |
| templates/front/pos-recon-gate.php | Included by TGS_POS_Recon_Gate::render_gate_page (live gate) | Keep, or reclassify to KEEP |

P2: five scripts (pagination, order-detail-modal, return-modal, return-tax-preview, tab-sync) have no caller on Pos Expiring, the only page that loads them. Removing their script tags from pos-layout-common.php would also mean editing a live template. That needs a browser check of load-time side effects and owner approval, so it was not done here.

## PH-3: separating the fallback and promotion ports from features

The hooks no longer import features/fallback or features/promotions. Earlier commits 8fa2f8dc, debe748f, 563eb8d1 and b1f9ba83 did this work:

- The fallback queue lives in application/fallbackStore.ts.
- IndexedDB lives in infrastructure/posDb.ts and bootSnapshot.ts.
- The promotion limit port lives in api/promoLimits.ts.
- The old path features/promotions/promoLimits.ts still re-exports normalizeLimits and PromoLimit.
- IndexedDB keys and scope are unchanged (fallbackQueue:v2:<scope>, legacy key fallbackQueue).

At 733c68b3, src/api, src/application, src/infrastructure and src/core contain no runtime or type import of src/features. FRAMEWORK.md line 7 ("Hiện hooks vẫn phụ thuộc features/fallback và features/promotions") is out of date. That file is outside this agent's area, so it was not edited.

This branch makes no source move and changes no sale-path file. It locks the boundary in place:

- scripts/check-architecture.mjs now forbids api, application, infrastructure, core, shared, components and lib from importing anything under src/features. This includes type-only and dynamic imports. src/lib and the non-ui part of src/components were not covered before.
- scripts/check-architecture.test.mjs is a new canary that runs 5 cases. First, the clean tree must pass. Then it plants 4 forbidden imports one at a time, each in a temporary file removed afterwards: api/hooks → features/fallback/localOrder, application type-only → features/promotions/pricing, lib dynamic → features/fallback/FallbackBanner, and infrastructure → features/promotions/promoLimits. The gate must reject each one.
- npm run architecture runs the gate followed by the canary.

## Test results (worktree D:\wt-pos-legacy, HEAD after commits)

| Gate | Result |
|---|---|
| npm ci | ok |
| npm run check | tsc, ESLint pass. Architecture: 324 modules, 0 cycles, 124 API operations. Canary 5/5. Contract fingerprint matches (43 call sites). Vitest 1309/1309 in 153 files. |
| node --test (contract, reconcile-pos, reconcile-fallback, trace-legacy) | 17/17 |
| check-wp-rest-contract.mjs (PHP 8.2.29) | 88 documented operations match 92 registrations |
| E2E_PORT=5282 npx playwright test --workers=3 (Edge) | 68/68 |
| E2E_WP_PORT=5283 npm run e2e:wp | 3/3 (new: shift + orders routes, no batch scripts requested) |
| npm run build:hybrid | pass, 142 manifest entries. dist byte-identical to the committed dist (git status clean). |
| php -l (PHP 8.2.29), all tracked PHP | 186/186 |
| php -n tests/test-price-rules.php · test-legacy-route-parity.php | all pass · 56/56 (was 38) |
| test-legacy-script-loader.php on disposable WP (read-only, temporary copy at WP root, removed afterwards; installed class-tmdpos-init.php identical to branch) | 6/6 |
| build-release.ps1 from git archive + Test-PosRelease.Tests.ps1 + Test-PosRelease.ps1 -PreviousArchive (733c68b3) | 3/3. 142 Vite entries. Rollback restored 553 files. ZIP 593 entries (base 595), 35 JS in assets/js (base 37). Both retired files absent; all 12 kept and 4 UNKNOWN present. SHA-256 1CD1C721DCA3470903678EE3AEFAB4E0B4C78A359693AD104F2BFDC5CF9D7A8D |
| Disposable multisite REST suite | not run (out of scope) |
| test-header-menu.php, test-mac-dinh-react.php | not run. They need a WP install of this branch, and test-mac-dinh-react writes a blog option. The code they cover is unchanged. |

## Proposed scores (no change to ACCEPTANCE-CHECKLIST, PROGRESS, CHANGELOG or VALIDATION)

| Item | Current | Proposed | Evidence |
|---|---|---|---|
| ARCH-4 Legacy PHP/JS elimination | 6.2/10 | 6.4/10 | 66/91 removed (was 64/91). Keep decisions for 12 files are now executable tests. The remaining batch is blocked by one live PHP page, with a concrete path in P1. |
| PH-1 Classification | ?/1 | 0.8/1 | All 14 batch scripts and 9 templates have per-file evidence. The 4 UNKNOWN still lack HAR and device evidence. |
| PH-3 Target architecture | ?/1 | 1/1 | No lower layer imports any feature. The gate is extended to lib and components, with a canary in npm run check. Old paths still re-export. FRAMEWORK.md line 7 needs a text update by its owner. |
