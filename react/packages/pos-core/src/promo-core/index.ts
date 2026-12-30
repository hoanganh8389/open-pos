// [2026-12-25 Võ Hoàng] G7 — danh sách Rule Contract bán hàng chép từ Core (đóng góp)
/**
 * KHUYẾN MÃI TẠI CHỖ (G7, kế hoạch KE-HOACH-DOC-LAP-KE-TOAN §5 dòng G7; chốt anh Hoàng 25/12 ý 1).
 *
 * Bản chép luật Core: bizcity-open-ketoan apps/api/src/modules/system/rule-contracts/index.ts @ 87b8bc1b2 — chỉ phần miền `sale`
 * (12 khuôn). Khuôn mua hàng (purchase.*) và approval.levels không thuộc máy bán nên không chép.
 * Bản PHP cùng luật: includes/promo-core/class-tgs-pos-promo-core.php (WP kiểm lại khi nhận đơn). Cổng TS == PHP: tests/test-km-mau.php.
 *
 * Engine cũ `../promo/engine.ts` (chép từ plugin tgs_selling_policy) GIỮ NGUYÊN cho đường cũ.
 */
export { SALE_RULE_CONTRACTS, getSaleRuleContract } from './registry'
export type { AnyRuleContract, FieldDoc, PublishIssue, RuleContract, Treatment, Vector } from './types'
export { evaluateLocalPolicies, listLocalPolicies, type LocalPolicyDef, type LocalPolicyView, type LocalEvaluateRequest, type LocalEvaluateResult, type LocalEvalLine, type LocalAvailability } from './evaluate'
export { jsLocaleCompare, collationKey } from './collate'
// [2026-12-30 Võ Hoàng] G7 — điền nhóm / nhãn / lô như Core cho shop local (đóng góp)
export { classChain, classLookup, fillClasses, fillLots, type ClassInfo, type ClassLookup, type LotRow } from './context'
