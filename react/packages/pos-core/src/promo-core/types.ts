// [2026-12-25 Võ Hoàng] G7 — chép NGUYÊN VĂN luật Core (đóng góp). Nguồn: bizcity-open-ketoan apps/api/src/modules/system/rule-contracts/types.ts @ 87b8bc1b2 (nhánh dev; tệp đổi lần cuối ở 69d65cd35).
// Không sửa luật ở đây: Core đổi thì chép lại cả tệp + chạy lại cổng TS == PHP (tests/test-km-mau.php). Chỉ đổi đường import (bỏ đuôi .js) cho khớp pos-core.
// @bizcity-layer P module-sdk
// [2026-11-08 01:40 PM Johnny Chu - Chu Hoàng Anh] PHASE-031 — W3a (S031-13, chữ chốt PHASE-031 · 00 §9.4): khuôn Rule Contract — luật của một loại chính sách, thuần và tất định
/**
 * RULE CONTRACT (ADR-0031 D-POL-3): khuôn luật của một loại chính sách nghiệp vụ. Thuần: không I/O, không đồng hồ, không
 * ngẫu nhiên — POS và Core chạy cùng luật ra cùng kết quả. Plugin ngoài (PHP, JS) không chạy được mã này; nó viết lại theo
 * `describe().spec` và tự kiểm bằng `describe().vectors` (đầu vào → đầu ra chuẩn).
 *
 * Nơi đặt (modules/system) là có chủ đích: tiền tố này đã có dòng ở bảng lớp, không phải sửa tests/conformance/lib/layers.mjs hay
 * packages/contracts/src/index.ts. W2b (IN-POL-004) KHÔNG dời xuống Platform: cửa nạp gọi qua `registerPolicyRecompute` ở platform (00 §14); nợ N031-1 đóng.
 */
import type { ZodType } from 'zod';

/** Cách ghi nhận kế toán của một kết quả — chỉ chỉ `reasonCode`, không số tài khoản (D030-3). */
export interface Treatment {
  /** Loại kết quả, vd 'gift'. */
  on: string;
  reasonCode: string;
  /** false cho tới khi kế toán trưởng xác nhận bảng lý do (Q031-5). */
  confirmed: boolean;
}

/** Một tham số của khuôn, viết tay cho `describe()` (không có zod-to-json-schema trong repo). */
export interface FieldDoc { name: string; type: string; required: boolean; doc: string }

/** Một sai sót cấu trúc lúc phát hành (mã POL-PUB-* sẽ gắn khi có thư viện mã cho chính sách). */
export interface PublishIssue { path: string; message: string }

export interface Vector<P, I, O> { name: string; params: P; input: I; output: O }

export interface RuleContract<P = unknown, I = unknown, O = unknown> {
  /** `<miền>.<loại>@<major>`, vd sale.promo.buy_x_get_y@1. */
  id: string;
  /** W3a chỉ có sale; purchase.* bọc engine mua hàng ở S031-11. */
  // [2026-11-21 09:20 AM Võ Hoàng] PHASE-031 — S031-11 (30-S031-11 §2.3): mở miền thành 'sale' | 'purchase' (minor, thêm giá trị); phát hành inline vẫn chỉ sale
  // [2026-11-21 05:10 PM Võ Hoàng] PHASE-031 — S031-7 (31-S031-7 §1 mục 1): thêm miền 'approval' (approval.levels@1, nội dung ở setting_values); không phát hành inline
  domain: 'sale' | 'purchase' | 'approval';
  title: string;
  params: ZodType<P, unknown>; // [2026-12-04 11:13 AM Johnny Chu - Chu Hoàng Anh] LOI-0.8 — zod 4: ZodType<đầu ra, đầu vào> (bỏ ZodTypeDef)
  /** Các sai sót chéo trường mà zod không nói được (vd maxGiftQty < get.qty). Rỗng = phát hành được. */
  publishChecks(p: P): PublishIssue[];
  /** Cửa sổ chiến dịch trong NỘI DUNG (khác hiệu lực của bản ở sổ đăng ký). */
  window(p: P): { from?: string; to?: string };
  evaluate(p: P, input: I): O;
  explain(p: P, o: O): string;
  treatment(o: O): Treatment[];
  describe(): { params: FieldDoc[]; spec: unknown; vectors: Vector<P, I, O>[] };
}

/** Kiểu đã xoá tham số, để giữ trong một danh sách. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type AnyRuleContract = RuleContract<any, any, any>;
