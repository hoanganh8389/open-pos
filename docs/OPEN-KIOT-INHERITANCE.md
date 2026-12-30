# OpenPOS → OpenKiot: kế thừa liên tục · PROPOSED

<!-- [2026-12-26 09:43 PM Johnny Chu - Chu Hoàng Anh] R0-OPEN-POS — hướng dẫn cho người góp và agent của open-pos: tra trước mã, chưng cất khi merge, luật về đúng repo chủ; retrofit đề xuất ở chế độ bóng, CHƯA áp dụng -->

Trạng thái: **PROPOSED** — chưa ai duyệt. Tài liệu này **không** đổi luật của repo và **không** thêm tệp nào ngoài chính nó; các tệp retrofit ở §5 chỉ là khuôn để chủ quyết (Q-R0-8). Thiết kế phía Kiot: `open-kiot/docs/research/08-continuous-inheritance.md` (nhánh `docs/r0-open-pos-inheritance`).

Mốc: open-pos `4fe8adb` · open-ketoan `f17bb61` · bizcity-platform `268df7e` · công cụ ghim của `@bizcity/cli` 0.9.15 = bizcity-platform `70f8f376` (open-silk@1fd75d9:packages/cli/inheritance.json:4).

## 1. Vì sao

Mỗi luật bán lẻ mới (combo, hạn mức, bill, thuế theo thuế suất…) mà OpenKiot phải đọc lại mã để tìm ra là một lần "trả tiền cho AI giải lại bài đã giải". Mục tiêu ở đây là **Less Rediscovery**: luật được ghi một lần ở đúng repo chủ, Kiot dùng lại có bằng chứng. Hôm nay open-pos chưa có đường nào cho việc đó: không `.github/`, không `AGENTS.md`, không `docs/silk/`, không LICENSE (ls ở open-pos@4fe8adb), không có trong Open BA (open-ba@9006cca:tools/sync-sources.mjs:27).

## 2. Cái gì giữ nguyên

- [LUAT-TOI-THUONG.md](../LUAT-TOI-THUONG.md) không đổi: open-pos tự đứng; mọi lời gọi sang tsm có đường lùi (open-pos@4fe8adb:LUAT-TOI-THUONG.md:10-14).
- **I-0** không đổi: không đổi luồng bán, logic bán, sổ (open-pos@4fe8adb:LUAT-TOI-THUONG.md:15). Kế thừa chỉ thêm tài liệu / biên nhận, không chạm đường bán.
- Không chép mã sang Kiot: Kiot nhận **đặc tả + vector**, không nhận mã (giấy phép: Q-R0-1).
- Không công cụ nào tự cherry-pick / merge / push sang open-kiot.

## 3. Hai bước: tra trước mã, chưng cất khi merge

| Bước | Khi nào | Op chính thức (qua `bizcity tool run` ở bản ghim) | Tệp / kết quả |
|---|---|---|---|
| Tra | trước commit mã đầu tiên của việc nghiệp vụ | `intake.start --task <T> --ref <ref> --target <nhánh> --query "<ý định>" --decision <CREATE/EVOLVE/REUSE/NO-OP> [--ids …]` (chạy `silk.find` + `silk.dupes` bên trong) | `docs/silk/intake/<T>.json`, commit **riêng, trước** mã (luật tổ tiên Git, platform@268df7e:tools/lib/silk-intake-record.mjs:68-73) |
| Tra thêm | khi repo chưa có sợi | `silk.find "<ý định>"` (tự tra Open BA), `library.search "<ý định>"` | đọc sợi repo khác; hỏi người chỉ đạo có áp dụng không |
| Chưng cất | trong cùng PR, sau commit mã | CREATE: `silk.new`; EVOLVE: `silk.evolve` (tăng `version`); rồi `silk.index`, `silk.check` | `docs/silk/<id>.silk.md`, `docs/silk/index.json` |
| Kiểm | trước khi merge | `silk.gate --base <b> --head <h> --pr-body <tệp>` (chỉ nhắc; `--strict` không có trong CLI — open-silk@1fd75d9:packages/cli/src/inheritance.mjs:54-55) | `NOT_BUSINESS · COVERED · MISSING · INVALID · UNKNOWN` |
| Báo cáo | khi việc thuộc cohort native | `intake.report …` | `bizcity_native_intake_report@1` |

Hạn chế đã biết: open-pos là PHP + React. Gate đọc `docs/silk/**` và Git nên dùng được; chỉ mục ký hiệu / library-use / capability-learning chỉ TS/JS hoặc loại repo PHP (platform@268df7e:tools/lib/silk-gate.mjs:18-24; docs/standard/BIZCITY-CAPABILITY-LEARNING-v1.md:29).

## 4. Luật đi về đâu

| Luật | Ví dụ thật | Silk ở |
|---|---|---|
| Chốt trong phiếu NT-BH, chạy ở module `pos` / lõi open-ketoan (tiền, sổ, thuế, khuyến mại, hạn mức) | NT-BH-144: tiền không đổi khi ghi combo; hạn mức đếm trọn bộ (open-ketoan@f17bb61:modules/pos/test/nt-bh-144-bill-combo.test.ts:44; nt-bh-144-han-muc-theo-bo.test.ts:9) | **open-ketoan** — PR open-pos ghi `Silk: REUSE hoanganh8389/open-ketoan:<id>@<ver> R0x` |
| Mẫu phía máy chỉ có ở open-pos | bill gom bộ: phần dư dồn phần bộ cuối; chênh thuế dồn thuế suất lớn tiền nhất (open-pos@4fe8adb:react/src/core/receipt.ts:98,106-114); ý định thanh toán idempotent, hàng đợi mất mạng | **open-pos** — chỉ sau khi có `docs/silk/` và vào Open BA (trước đó `REUSE hoanganh8389/open-pos:<id>` không giải được ⇒ UNKNOWN) |
| Trình bày thuần | theme ngày lễ, đổi nhãn | không có Silk — `Silk: NO-OP — <lý do>` |

Không tạo ở open-pos bản sao của một sợi open-ketoan.

## 5. Retrofit đề xuất (CHƯA áp dụng — chờ Q-R0-8)

**(a) `AGENTS.md`.** Khối quản lý `<!-- bizcity:loi-truoc@1 … -->` **không viết tay**: sinh bằng `bizcity tool run agents-block.write` ở bản Platform ghim (khuôn platform@268df7e:templates/loi-truoc/AGENTS-khoi.md:1-49). Phần riêng của repo, đặt **ngoài** khối:

```markdown
# AGENTS.md — open-pos
Đọc trước: LUAT-TOI-THUONG.md (P-0 ý 4, I-0). Luật đó đứng trên mọi mục dưới.
## Kế thừa cho OpenKiot
- Việc chạm luật bán: tra `silk.find` trước. Luật chốt ở phiếu NT-BH (open-ketoan) ⇒ REUSE / EVOLVE sợi open-ketoan, không tạo sợi ở đây.
- Sợi ở repo này chỉ cho mẫu phía máy (bill, hàng đợi mất mạng, ý định thanh toán).
- Mỗi PR ghi một dòng "Kế thừa cho OpenKiot: yes / no / unknown — lý do". Không đoán "no".
<!-- khối bizcity:loi-truoc@1 do agents-block.write chèn dưới đây -->
```

**(b) `.github/pull_request_template.md`** — chép từ platform@268df7e:templates/loi-truoc/pull_request_template.md, thêm một dòng ngay dưới dòng `**Silk:**` (:15):

```markdown
**Kế thừa cho OpenKiot:** <!-- yes / no / unknown — lý do; yes ⇒ ghi Silk id@version và test để Kiot làm vector. Đề xuất R0, công cụ chưa đọc dòng này (Q-R0-9). -->
```

**(c) `docs/silk/README.md` + `docs/silk/gate.json`.** Gate đọc `gate.json` ở **base** (PR không tự nới cổng), khoá `business_paths`, glob `*` / `**` (platform@268df7e:tools/lib/silk-gate-check.mjs:129-138):

```json
{
  "$comment": "PROPOSED R0 — đường nghiệp vụ của open-pos; chỉ nhắc, không chặn. Đo bằng silk.shadow trước khi commit.",
  "business_paths": ["react/packages/pos-core/src/**", "react/src/features/**", "react/openapi/pos.yaml", "includes/**.php"]
}
```

`docs/silk/README.md`: chép khuôn `templates/business-app-starter/docs/silk/README.md` của Platform, thêm câu "Luật tiền / sổ của module pos ở open-ketoan; sợi ở đây chỉ cho mẫu phía máy".

Cảnh báo báo nhầm: `react/src/features/**` có cả giao diện; open-ketoan từng bỏ đường web vì đo bóng ra 2 báo nhầm (open-silk@1fd75d9:docs/phases/PHASE-009-UNIVERSAL-INHERITANCE-UPGRADE/56-SILK-COMPLETION-GATE.md:153). Đo thử đã chạy (Platform ở `70f8f376`, `git archive` vào thư mục tạm; 20 PR merge gần nhất từ `gh pr list`): `node <tạm>/tools/silk.mjs gate --repo open-pos --shadow prs.json --business-path …` (bốn đường trên) ⇒ exit 0; 3 PR nghiệp vụ đều `MISSING` (#283, #297, #299), 17 PR `UNKNOWN` mã `MERGE_NOT_FOUND` (commit merge không có trong worktree detached ở `4fe8adb` — PR mới hơn hoặc merge vào nhánh `ot-chuong`). Không đọc được tỉ lệ báo nhầm từ mẫu này; cần chạy lại trên clone đủ nhánh.

**(d) CI bóng** — phác thảo, **không** `--strict`, không chặn merge (Q-SCG-2):

```yaml
# .github/workflows/silk-shadow.yml — PROPOSED, chưa chạy
name: silk-gate (bóng)
on: pull_request
jobs:
  gate:
    runs-on: ubuntu-latest
    continue-on-error: true
    steps:
      - uses: actions/checkout@v4
        with: { fetch-depth: 0 }
      - run: git clone --filter=blob:none https://github.com/hoanganh8389/bizcity-platform ../bizcity-platform && git -C ../bizcity-platform checkout 70f8f376caaeacde2642482000f657e491ecd7a9
      - env: { BODY: "${{ github.event.pull_request.body }}" }
        run: printf '%s' "$BODY" > "$RUNNER_TEMP/pr.md"
      - run: node ../bizcity-platform/tools/silk.mjs gate --repo . --base origin/${{ github.base_ref }} --head HEAD --pr-body "$RUNNER_TEMP/pr.md" --json | tee "$RUNNER_TEMP/gate.json"
```

Ghi chú: gọi Platform trực tiếp ở commit ghim là tương đương `bizcity tool run silk.gate` khi repo chưa có `@bizcity/cli` (open-pos không có `package.json` ở gốc). Không repo nào trong hệ hôm nay chạy gate trong CI (grep `.github/workflows` open-ketoan, open-silk, platform: 0).

## 6. Ví dụ PR và biên nhận (VÍ DỤ — việc giả định, không có thật)

Thân PR:

```markdown
## Thay đổi
VÍ DỤ: bill in "Combo <tên> × n" cho đơn đọc lại từ màn Đơn hàng.
**Silk:** REUSE hoanganh8389/open-ketoan:catalog.combo-identity@0.1.0 R02
**Kế thừa cho OpenKiot:** unknown — Kiot chưa có bill (P3-3); ghi vector khi Kiot mở bill.
## Kiểm
<lệnh test + số pass / fail / skip>
```

Biên nhận `docs/silk/intake/VIDU-001.json` (đúng trường `bizcity_native_intake_start@1`, platform@268df7e:tools/lib/silk-intake-record.mjs:44; mẫu thật cùng dạng: open-ketoan@f17bb61:docs/silk/intake/UIU-10-M3-SO-CAI.json):

```json
{
  "schema_version": "bizcity_native_intake_start@1",
  "task_id": "VIDU-001",
  "ref": "VÍ DỤ — không phải việc thật",
  "target_branch": "main",
  "base_sha": "4fe8adbd6145e6147c81cdcb69ff260c6ea4639f",
  "discovery": [
    { "op": "silk.find", "query": "in lại bill combo từ màn đơn hàng", "status": "NOT_FOUND", "ids": [], "result_digest": "sha256:<do công cụ tính>", "at": "<do công cụ ghi>" },
    { "op": "silk.dupes", "query": "in lại bill combo từ màn đơn hàng", "status": "OK", "ids": [], "result_digest": "sha256:<do công cụ tính>", "at": "<do công cụ ghi>" },
    { "op": "library.search", "query": "in lại bill combo từ màn đơn hàng", "status": "LIBRARY_ONLY", "ids": ["hoanganh8389/open-ketoan:catalog.combo-identity"], "result_digest": "sha256:<do công cụ tính>", "at": "<do công cụ ghi>" }
  ],
  "initial_decision": { "decision": "REUSE", "ids": ["hoanganh8389/open-ketoan:catalog.combo-identity"] }
}
```

Biên nhận do `intake.start` sinh; không viết tay. Đề xuất Q-R0-9 sẽ thêm (tuỳ chọn) `asset_decisions[].targets[]` để ghi đích Kiot — chưa có trong schema.

## 7. Chủ cần quyết

- **Q-R0-1** (B03): ghi CAU-HOI-P0 Q11 vào ADR-0006 của Kiot và thêm LICENSE GPL-2.0-or-later + NOTICE vào open-pos (hôm nay chỉ `bizcity.app.json` ghi `GPL-2.0-or-later`, `public: false` — open-pos@4fe8adb:bizcity.app.json:6,8). Đề xuất: có.
- **Q-R0-8** (B08): đưa open-pos vào Open BA (`library/repos.json`, `SOURCE_REPOS`, `daily-scoreboard.yml`) và cho retrofit (a)–(d) ở chế độ bóng. Đề xuất: có, bóng trước.
