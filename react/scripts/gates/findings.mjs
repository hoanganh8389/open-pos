// Known findings at the time the gates were introduced (22/12). Each group becomes baseline entries keyed by the
// finding key, so the gate stays green on known debt but fails on anything new, on growth, or on a stale entry.
// Notes are the reason the item is accepted for now and the action owed; the integration step tracks them.
export const FINDING_GROUPS = [
  ['RULE-1', /^duplicate:/, 'RULE-1-F1', 'promo/engine.ts keeps a private unitKey helper (same trim+lowercase as units.ts); merge when the promo engine is next touched.'],
  ['RULE-1', /^math-round:/, 'RULE-1-F2', 'Math.round in money modules outside @tgs/pos-core; many are sale path (I-0): review by separate PR, ratchet prevents growth.', true],
  ['RULE-1', /^dual-no-parity:/, 'RULE-1-F3', 'Unit price by sale unit exists in PHP (TGS_POS_Price_List) and TS (units.ts) without a cross-language parity fixture.'],
  ['RULE-2', /^bypass:/, 'RULE-2-F1', 'Direct fetch in auth/customerGateway/einvoice/qrGateway/fallbackStore; sale path (I-0) so not refactored here.', true],
  ['RULE-3', /^primitive:/, 'RULE-3-F1', 'Local Card component in OnlineOrdersPage duplicates components/ui/card.'],
  ['RULE-3', /^raw-table:/, 'RULE-3-F2', 'Raw <table> in StockOthersDialog instead of shared table.', true],
  ['RULE-3', /^native-dialog:/, 'RULE-3-F3', 'Native dialog.'],
  ['RULE-4', /^non-production:/, 'RULE-4-F1', 'Hybrid build bundles MSW (env-gated in main.tsx) and routes /dev/api in production; decide with owner before removing.'],
  ['RULE-4', /^cross-feature-legacy:/, 'RULE-4-F2', 'Seven features import features/sale/legacy/pageTabs; expose it from a public module or shared/.'],
  ['RULE-5', /^legacy-framework:/, 'RULE-5-F1', 'Alpine.js, DataTables and Owl Carousel ship for the remaining PHP pages; retire with MIGRATE pages.'],
  ['RULE-7', /^unreachable:/, 'RULE-7-F1', 'pos-compact-account.php and pos-compact-menu.php have no loader left (React header uses TGS_POS_Header_Menu).'],
  ['RULE-7', /^missing-include:/, 'RULE-7-F2', 'Network admin page includes admin-views/network-pos-permissions.php deleted in 8c358923 (PHP warning, empty page).'],
  ['RULE-7', /^missing-template:/, 'RULE-7-F3', 'page_template filter in include/class-tmdpos-init.php still returns 20 removed templates; React shell redirect at template_include:99 normally wins.'],
  ['RULE-7', /^dynamic-include:/, 'RULE-7-F4', 'Unresolved dynamic include.'],
  ['RULE-8', /^legacy-js:/, 'RULE-8-F1', 'Handwritten legacy JS still shipped (4 UNKNOWN per MIGRATION.md; the 14 MIGRATE were retired 22/12).'],
  ['RULE-9', /^third-party:/, 'RULE-9-F1', 'Public unauthenticated third-party hosts (VietQR business lookup, VietinBank portal link, YouTube embed); no credentials sent.'],
  ['RULE-10', /^untested:/, 'RULE-10-F1', 'Financial mutation call sites without a unit or e2e test reference.'],
  ['GATE-1', /^p0-without-test:POS-SEC-08$/, 'GATE-1-F2', 'POS-SEC-08 lies outside this repo, in open-ketoan (a staff ticket of shop MAU02 can sell on MAU01). Reproduction test and fix are tracked in open-ketoan. Owner approved this baseline entry on 2026-12-22 (only approved exception).'],
  ['GATE-1', /^p0-without-test:/, 'GATE-1-F1', 'P0 regression row in REGRESSIONS.md without an existing reproduction test (BRANCH_CHANGED was closed 22/12 by src/api/branchChanged.test.ts, src/features/checkout/branchChanged.checkout.test.tsx, e2e/branch-changed.spec.ts).'],
  ['GATE-2', /^no-idempotency:/, 'GATE-2-F1', 'Back-office POSTs without Idempotency-Key; protected by useSubmitGuard on the caller only.'],
  ['GATE-4', /^rest-login-only:/, 'GATE-4-F1', 'REST routes check only is_user_logged_in (qr, quy/cash-fund, fallback, einvoice gateway, qr-config); on multisite any network user passes. Sale path for qr/fallback: separate PR.'],
  ['GATE-4', /^ajax-no-capability:/, 'GATE-4-F2', 'Legacy AJAX handlers verify nonce + login but no capability/shop permission.'],
  ['GATE-4', /^ajax-no-nonce:/, 'GATE-4-F3', 'tgs_pos_log_logout_reason writes a capped log without nonce (documented public diagnostics).'],
  ['GATE-4', /^ajax-orphan-hook:/, 'GATE-4-F4', 'Activity logger hooks AJAX actions whose handlers are no longer registered by this plugin.'],
  ['GATE-4', /^ajax-unresolved:/, 'GATE-4-F6', 'AJAX callback not statically resolvable.'],
  ['GATE-5', /^jwt:tracked:docs\/tailieuviettel\.text$/, 'GATE-5-F1', 'Vendor (Viettel) API sample with signed JWTs, all expired (2022-2025); shipped in the release ZIP under docs/. Redact or exclude from release.'],
  ['GATE-5', /^jwt:zip:docs\/tailieuviettel\.text$/, 'GATE-5-F1', 'Same vendor sample inside the release ZIP.'],
  ['GATE-5', /^secret-file:tracked:react\/\.env\.hybrid$/, 'GATE-5-F2', 'False positive: build-mode file with VITE_API_MODE/VITE_API_REAL only, no secret values.'],
  ['GATE-5', /^assigned-secret:tracked:react\/src\/features\/backoffice\/backoffice\.test\.ts$/, 'GATE-5-F3', 'False positive: fake test token t-chinh-sach for the mock API.'],
]

export function groupFor(gate, key) {
  return FINDING_GROUPS.find(([g, re]) => g === gate && re.test(key))
}
