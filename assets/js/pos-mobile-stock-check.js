/**
 * MÀN "KIỂM HÀNG" TRÊN ĐIỆN THOẠI (mobile-v2) — Kiểm đặc biệt / Kiểm tổng cửa hàng.
 * =============================================================================
 *
 * Cùng dữ liệu với Báo cáo tồn kho máy tính (pos-stock-report.js):
 *   - tồn:            tgs_pos_stock_report   (TGS_POS_Stock_Report_Service::get_rows)
 *   - mã phát sinh:   tgs_pos_stock_moved_skus (Kiểm đặc biệt — như Sổ kho theo mặt hàng)
 * Thêm riêng cho điện thoại:
 *   - dấu "đã kiểm" + ghi chú: tgs_pos_stock_check_marks / _mark (lưu máy chủ, theo shop + ngày)
 *   - quét barcode xem tồn 1 mã: tgs_pos_stock_lookup_code (tồn tính NGAY lúc quét)
 *
 * ── LUẬT ─────────────────────────────────────────────────────────────────
 *  • Vào màn / bấm "Làm mới" = LUÔN lấy dữ liệu mới nhất từ máy chủ.
 *  • Quét barcode mở HỘP RIÊNG. Danh sách phía sau đứng yên: không tải lại,
 *    không cuộn, không nhảy tới mã vừa quét — đang kiểm tới đâu vẫn ở đó.
 *  • Không xuất Excel (điện thoại xem thẳng).
 *
 * Gắn thêm vào window.posMobileFlowMethods (nạp SAU pos-mobile-flow.js, TRƯỚC
 * pos-tailwind.js) — initPosApp() trộn cả khối này vào app như các màn khác.
 */
(function () {
  "use strict";

  if (!window.posMobileFlowMethods) return;

  const MODE_KEY = "tgs_pos_msc_mode";

  function todayIso() {
    const d = new Date();
    return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  }

  function yesterdayIso() {
    const d = new Date();
    d.setDate(d.getDate() - 1);
    return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
  }

  function viShort(iso) {
    const m = String(iso || "").match(/^(\d{4})-(\d{2})-(\d{2})$/);
    return m ? m[3] + "/" + m[2] : String(iso || "");
  }

  const WEEKDAYS = ["Chủ nhật", "Thứ hai", "Thứ ba", "Thứ tư", "Thứ năm", "Thứ sáu", "Thứ bảy"];

  function fold(s) {
    return String(s || "")
      .normalize("NFD")
      .replace(/[̀-ͯ]/g, "")
      .replace(/đ/g, "d")
      .replace(/Đ/g, "D")
      .toLowerCase();
  }

  /* Khoá tìm kiếm đã bỏ dấu, tính 1 lần cho mỗi dòng (gõ phím không phải fold lại ~2.000 mã) */
  const searchKeyCache = new WeakMap();
  function searchKey(r) {
    let k = searchKeyCache.get(r);
    if (k === undefined) {
      k = fold(r.sku + " " + (r.name || "") + " " + (r.alias || ""));
      searchKeyCache.set(r, k);
    }
    return k;
  }
  /** Giống ô tìm hàng màn bán: mọi từ gõ vào đều phải có (không cần đúng thứ tự). 0 = không khớp; số lớn = khớp tốt hơn. */
  function matchScore(r, q, words) {
    const key = searchKey(r);
    for (let i = 0; i < words.length; i++) { if (key.indexOf(words[i]) === -1) return 0; }
    const sku = fold(r.sku), alias = fold(r.alias || "");
    if (sku === q || alias === q) return 4;
    if (sku.indexOf(q) === 0 || alias.indexOf(q) === 0) return 3;
    if (key.indexOf(q) !== -1) return 2;
    return 1;
  }
  // Dòng "ngoài danh sách kiểm" trong kết quả tìm gần nhất (không để trong state Alpine cho khỏi vẽ lại vòng lặp)
  let extraSkus = new Set();

  function post(action, fields) {
    const cfg = window.posTailwindConfig || {};
    const fd = new FormData();
    fd.append("action", action);
    fd.append("nonce", cfg.nonce || "");
    Object.keys(fields || {}).forEach((k) => fd.append(k, fields[k]));
    return fetch(cfg.ajaxUrl || "/wp-admin/admin-ajax.php", {
      method: "POST",
      body: fd,
      credentials: "same-origin",
      cache: "no-store",
    }).then((r) => r.json());
  }

  Object.assign(window.posMobileFlowMethods, {
    /* ── Trạng thái ─────────────────────────────────────────────────────── */
    mscMode: "",            // 'special' | 'full'
    mscDate: "",
    mscRows: [],
    mscAllRows: [],         // tồn TOÀN cửa hàng (Kiểm đặc biệt: để gõ tìm gợi ý cả mã ngoài danh sách)
    mscHasLayout: false,    // shop đã cấu hình "Sắp xếp kệ kiểm kho" -> tiêu đề nhóm = tên kệ
    mscMoved: {},
    mscMarks: {},
    mscLoading: false,
    mscError: "",
    mscLoadedAt: "",
    mscSearch: "",
    mscFilter: "all",       // all | todo | done
    mscHideZero: false,     // bật = ẩn mã tồn đúng 0 (kiểm vô ích); mặc định KHÔNG lọc. Tồn âm vẫn hiện.
    mscLimit: 60,
    mscScanMode: false,
    mscScan: { open: false, loading: false, code: "", row: null, error: "" },
    mscNote: { open: false, sku: "", name: "", text: "", saving: false },
    // Hộp hỏi "Kiểm lại hàng hôm qua?" (hop-hoi-kiem-hom-qua.php) — thay window.confirm
    mscAsk: { open: false, action: "", mode: "special" },

    /* ── Vào màn ─────────────────────────────────────────────────────────── */
    /**
     * @param {string} mode 'special' | 'full'
     * @param {string} day  'today' | 'yesterday' — hôm qua: kiểm các mã phát sinh
     *                      HÔM QUA (hôm qua bận chưa kiểm). Tồn vẫn là số hiện tại.
     */
    mscOpen(mode, day) {
      if (day === "yesterday" && !this.mscAsk.ok) {
        this.mscAsk = { open: true, action: "open", mode: mode };
        return;
      }
      this.mscAsk = { open: false, action: "", mode: "special" };
      this.mscMode = mode === "full" ? "full" : "special";
      try { localStorage.setItem(MODE_KEY, this.mscMode); } catch (e) {}
      this.mscDate = day === "yesterday" ? yesterdayIso() : todayIso();
      this.mscSearch = "";
      this.mscFilter = "all";
      this.mscRows = [];
      this.mobileGo("kiem_hang");
      this.mscLoad();
    },

    /** x-init của màn: tải lại trang mà đang đứng ở màn này thì nạp lại dữ liệu */
    mscEnsure() {
      if (!this.mscMode) {
        let m = "";
        try { m = localStorage.getItem(MODE_KEY) || ""; } catch (e) {}
        this.mscMode = m === "full" ? "full" : "special";
      }
      if (!this.mscDate) this.mscDate = todayIso();
      if (!this.mscRows.length && !this.mscLoading) this.mscLoad();
    },

    mscTitle() {
      return this.mscMode === "full" ? "Kiểm tổng cửa hàng" : "Kiểm đặc biệt";
    },
    /** Người dùng bấm "Kiểm hàng hôm qua" trong hộp hỏi → làm tiếp việc đang chờ */
    mscAskOk() {
      const a = this.mscAsk;
      this.mscAsk = { open: false, action: a.action, mode: a.mode, ok: true };
      if (a.action === "setday") this.mscSetDay("yesterday");
      else this.mscOpen(a.mode, "yesterday");
    },
    /** "Thứ bảy, 27/09/2026" */
    mscYesterdayLabel() {
      const d = new Date();
      d.setDate(d.getDate() - 1);
      return WEEKDAYS[d.getDay()] + ", " + String(d.getDate()).padStart(2, "0") + "/" +
        String(d.getMonth() + 1).padStart(2, "0") + "/" + d.getFullYear();
    },
    mscIsYesterday() {
      return this.mscDate === yesterdayIso();
    },
    /** "hôm nay" / "hôm qua (27/09)" — dùng trong các câu trên màn */
    mscDayText() {
      if (this.mscDate === todayIso()) return "hôm nay";
      if (this.mscIsYesterday()) return "hôm qua (" + viShort(this.mscDate) + ")";
      return "ngày " + viShort(this.mscDate);
    },
    mscSub() {
      const day = this.mscMode === "special"
        ? (this.mscIsYesterday() ? "Hôm qua " + viShort(this.mscDate) : "Hôm nay") + " · "
        : "";
      return day + (this.mscLoadedAt ? "Số liệu lúc " + this.mscLoadedAt : "Đang tải…");
    },
    /** Nút Hôm nay / Hôm qua trong màn Kiểm đặc biệt */
    mscSetDay(day) {
      const want = day === "yesterday" ? yesterdayIso() : todayIso();
      if (want === this.mscDate) return;
      if (day === "yesterday" && !this.mscAsk.ok) {
        this.mscAsk = { open: true, action: "setday", mode: this.mscMode };
        return;
      }
      this.mscAsk = { open: false, action: "", mode: "special" };
      this.mscDate = want;
      this.mscRows = [];
      this.mscSearch = "";
      this.mscFilter = "all";
      this.mscResetLimit();
      this.mscLoad();
    },

    /**
     * LẤY DỮ LIỆU MỚI NHẤT: tồn + (mã phát sinh) + dấu đã kiểm, song song.
     * Không xoá danh sách đang hiện trước khi có dữ liệu mới — đang kiểm giữa
     * chừng bấm Làm mới thì danh sách chỉ cập nhật số, không nháy trắng.
     */
    mscLoad() {
      if (this.mscLoading) return;
      this.mscLoading = true;
      this.mscError = "";
      const date = this.mscDate || todayIso();
      const reqs = [
        post("tgs_pos_stock_report", {}),
        this.mscMode === "special"
          ? post("tgs_pos_stock_moved_skus", { from: date, to: date })
          : Promise.resolve(null),
        post("tgs_pos_stock_check_marks", { date }),
        // Thứ tự kệ riêng của shop (Thiết lập → Sắp xếp kệ kiểm kho trên máy tính). Lỗi/chưa có = xếp như cũ.
        post("tgs_pos_shelf_layout_get", {}).catch(() => null),
      ];
      Promise.all(reqs)
        .then(([rep, moved, marks, layout]) => {
          if (!rep || !rep.success) throw new Error((rep && rep.data && rep.data.message) || "Không tải được tồn kho.");
          let rows = Array.isArray(rep.data.rows) ? rep.data.rows : [];
          const allRows = rows.slice();
          if (this.mscMode === "special") {
            if (!moved || !moved.success) throw new Error((moved && moved.data && moved.data.message) || "Không lấy được mã phát sinh.");
            this.mscMoved = moved.data.items || {};
            rows = rows.filter((r) => Object.prototype.hasOwnProperty.call(this.mscMoved, String(r.sku)));
          } else {
            this.mscMoved = {};
          }
          // Đi kiểm theo KỆ: gom theo nhóm hàng (thứ tự nhóm như bảng máy tính), trong nhóm theo mã
          // Có cấu hình kệ: mã đã xếp đi trước theo (kệ, vị trí), mã chưa xếp để cuối theo nhóm hàng như cũ.
          const shelvesCfg = (layout && layout.success && Array.isArray(layout.data.shelves)) ? layout.data.shelves : [];
          const at = {};
          shelvesCfg.forEach((sh, si) => (sh.skus || []).forEach((k, pi) => { at[String(k)] = { s: si, p: pi, name: sh.name }; }));
          this.mscHasLayout = shelvesCfg.length > 0;
          allRows.forEach((r) => { const a = at[String(r.sku)]; r.__shelf = a ? a.name : ""; });
          const byShelf = (a, b) => {
            const A = at[String(a.sku)], B = at[String(b.sku)];
            if (A || B) {
              if (A && B) return (A.s - B.s) || (A.p - B.p);
              return A ? -1 : 1;
            }
            const ga = Number(a.strategic_sort_order), gb = Number(b.strategic_sort_order);
            const oa = Number.isFinite(ga) ? ga : 9e15, ob = Number.isFinite(gb) ? gb : 9e15;
            return oa !== ob ? oa - ob : String(a.sku).localeCompare(String(b.sku));
          };
          rows.sort(byShelf);
          allRows.sort(byShelf);
          this.mscRows = rows;
          this.mscAllRows = allRows;
          this.mscMarks = (marks && marks.success && marks.data.marks) || {};
          const d = new Date();
          this.mscLoadedAt = String(d.getHours()).padStart(2, "0") + ":" + String(d.getMinutes()).padStart(2, "0");
        })
        .catch((e) => { this.mscError = e.message || "Không tải được dữ liệu."; })
        .then(() => { this.mscLoading = false; });
    },

    /* ── Danh sách ─────────────────────────────────────────────────────────*/
    mscIsDone(sku) {
      const m = this.mscMarks[String(sku)];
      return !!(m && Number(m.c) === 1);
    },
    mscNoteOf(sku) {
      const m = this.mscMarks[String(sku)];
      return m && m.note ? String(m.note) : "";
    },
    /**
     * Không gõ: danh sách kiểm như cũ. Có gõ: tìm như ô tìm hàng màn bán (mọi từ, bỏ dấu) —
     * mã ĐANG KIỂM lên đầu, sau đó (Kiểm đặc biệt) gợi ý thêm mã khác trong cửa hàng để kiểm luôn.
     */
    mscFiltered() {
      const q = fold(this.mscSearch).trim().replace(/\s+/g, " ");
      const pass = (r) => {
        if (this.mscFilter === "todo" && this.mscIsDone(r.sku)) return false;
        if (this.mscFilter === "done" && !this.mscIsDone(r.sku)) return false;
        if (this.mscHideZero && Number(r.qty) === 0) return false;
        return true;
      };
      extraSkus = new Set();
      if (!q) {
        // Kiểm đặc biệt: mã NGOÀI danh sách đã được tích / ghi chú (qua ô tìm) -> hiện tiếp ở cuối, dưới ranh giới
        const base = this.mscRows.filter(pass);
        if (this.mscMode !== "special" || !this.mscAllRows.length) return base;
        const have = new Set(this.mscRows.map((r) => String(r.sku)));
        const added = this.mscAllRows.filter((r) => {
          const sku = String(r.sku), m = this.mscMarks[sku];
          return !have.has(sku) && m && (Number(m.c) === 1 || m.note) && pass(r);
        });
        added.forEach((r) => extraSkus.add(String(r.sku)));
        return base.concat(added);
      }

      const words = q.split(" ");
      const rank = (list) => list
        .map((r, i) => ({ r, i, s: pass(r) ? matchScore(r, q, words) : 0 }))
        .filter((x) => x.s > 0)
        .sort((a, b) => (b.s - a.s) || (a.i - b.i))
        .map((x) => x.r);
      const inList = rank(this.mscRows);
      if (this.mscMode !== "special" || !this.mscAllRows.length) return inList;
      const have = new Set(this.mscRows.map((r) => String(r.sku)));
      const extra = rank(this.mscAllRows.filter((r) => !have.has(String(r.sku))));
      extra.forEach((r) => extraSkus.add(String(r.sku)));
      return inList.concat(extra);
    },
    /** Hiện dần từng trang cho nhẹ (Kiểm tổng ~2.000 mã) + chèn tiêu đề nhóm hàng khi đổi nhóm */
    mscVisible() {
      const list = this.mscFiltered().slice(0, this.mscLimit);
      let last = null;
      const searching = !!fold(this.mscSearch).trim();
      return list.map((r) => {
        let g;
        if (extraSkus.has(String(r.sku))) g = searching ? "Mã khác trong cửa hàng (ngoài danh sách kiểm)" : "Mã kiểm thêm (ngoài danh sách)";
        else if (searching) g = this.mscMode === "special" ? "Đang trong danh sách kiểm" : "";
        else if (r.__shelf) g = "📍 " + r.__shelf;
        else {
          const grp = (Array.isArray(r.strategic_groups) && r.strategic_groups[0]) || "Chưa phân nhóm";
          g = this.mscHasLayout ? "Chưa xếp kệ · " + grp : grp;
        }
        const head = g !== last ? g : "";
        last = g;
        return { r, head, extra: extraSkus.has(String(r.sku)) };
      });
    },
    mscProgress() {
      const total = this.mscRows.length;
      let done = 0;
      this.mscRows.forEach((r) => { if (this.mscIsDone(r.sku)) done++; });
      return { done, total, pct: total ? Math.round((done * 100) / total) : 0 };
    },
    mscZeroCount() {
      let n = 0;
      this.mscRows.forEach((r) => { if (Number(r.qty) === 0) n++; });
      return n;
    },
    mscMore() { this.mscLimit += 100; },
    mscResetLimit() { this.mscLimit = 60; },
    mscMovedOf(sku) {
      const it = this.mscMoved[String(sku)];
      return it && it.summary ? String(it.summary) : "";
    },
    mscFmt(n) {
      const v = Math.round(Number(n || 0) * 100) / 100;
      return v.toLocaleString("vi-VN");
    },

    /* ── Đánh dấu / ghi chú ────────────────────────────────────────────── */
    mscSaveMark(sku, fields) {
      return post("tgs_pos_stock_check_mark", Object.assign({ date: this.mscDate || todayIso(), sku }, fields))
        .then((res) => {
          if (!res || !res.success) throw new Error((res && res.data && res.data.message) || "Không lưu được.");
          const next = Object.assign({}, this.mscMarks);
          if (res.data.mark) next[sku] = res.data.mark; else delete next[sku];
          this.mscMarks = next;
          return res.data.mark;
        });
    },
    mscToggle(sku) {
      sku = String(sku);
      const was = this.mscIsDone(sku);
      // Đổi ngay trên màn cho nhanh tay; lỗi thì trả lại
      const next = Object.assign({}, this.mscMarks);
      next[sku] = Object.assign({}, next[sku] || { note: "" }, { c: was ? 0 : 1 });
      this.mscMarks = next;
      this.mscSaveMark(sku, { checked: was ? "0" : "1" }).catch((e) => {
        const back = Object.assign({}, this.mscMarks);
        back[sku] = Object.assign({}, back[sku] || {}, { c: was ? 1 : 0 });
        this.mscMarks = back;
        this.showToast && this.showToast("error", e.message);
      });
    },
    mscOpenNote(sku, name) {
      this.mscNote = { open: true, sku: String(sku), name: String(name || ""), text: this.mscNoteOf(sku), saving: false };
      this.$nextTick(() => {
        const el = document.getElementById("msc-note-text");
        if (el) el.focus();
      });
    },
    mscSaveNote(alsoCheck) {
      const n = this.mscNote;
      if (!n.sku || n.saving) return;
      n.saving = true;
      const fields = { note: n.text || "" };
      if (alsoCheck) fields.checked = "1";
      this.mscSaveMark(n.sku, fields)
        .then(() => {
          this.mscNote = { open: false, sku: "", name: "", text: "", saving: false };
          if (this.mscScan.open && this.mscScan.row && this.mscScan.row.sku === n.sku) {
            this.mscScan = Object.assign({}, this.mscScan);
          }
        })
        .catch((e) => {
          n.saving = false;
          this.showToast && this.showToast("error", e.message);
        });
    },

    /* ── Quét barcode xem tồn (hộp riêng, danh sách đứng yên) ──────────── */
    mscStartScan() {
      if (this.cameraEnabled === false) {
        this.showToast && this.showToast("warning", "Quét camera đang tắt trong Cấu hình POS");
        return;
      }
      const el = document.getElementById("barcodeCaptureModal");
      if (!el || !window.bootstrap) {
        this.showToast && this.showToast("error", "Không mở được máy quét.");
        return;
      }
      this.mscScanMode = true;
      /*
       * Máy quét đóng modal TRƯỚC rồi ~150ms sau mới đẩy mã ra, nên không tắt
       * cờ ngay lúc modal đóng — tắt trễ để mã vừa quét vẫn về đúng màn này
       * (không rơi vào ô tìm hàng của màn bán).
       */
      const off = () => {
        el.removeEventListener("hidden.bs.modal", off);
        setTimeout(() => { this.mscScanMode = false; }, 1200);
      };
      el.addEventListener("hidden.bs.modal", off);
      bootstrap.Modal.getOrCreateInstance(el).show();
    },
    mscOnScan(code) {
      this.mscScanMode = false;
      const clean = String(code || "").replace(/[\u0000-\u001f\u007f]/g, "").trim();
      if (!clean) return;
      this.mscLookup(clean);
    },
    /** Tra 1 mã (quét hoặc gõ tay) — tồn tính ngay lúc tra */
    mscLookup(code) {
      this.mscScan = { open: true, loading: true, code, row: null, error: "" };
      post("tgs_pos_stock_lookup_code", { code, date: this.mscDate || todayIso() })
        .then((res) => {
          if (!res || !res.success) throw new Error((res && res.data && res.data.message) || "Không tra được mã.");
          const row = res.data.row;
          if (row.mark) {
            const next = Object.assign({}, this.mscMarks);
            next[row.sku] = row.mark;
            this.mscMarks = next;
          }
          this.mscScan = { open: true, loading: false, code, row, error: "" };
        })
        .catch((e) => { this.mscScan = { open: true, loading: false, code, row: null, error: e.message }; });
    },
    mscScanInList() {
      const row = this.mscScan.row;
      if (!row) return false;
      return this.mscRows.some((r) => String(r.sku) === String(row.sku));
    },
    mscCloseScan() {
      this.mscScan = { open: false, loading: false, code: "", row: null, error: "" };
    },
  });
})();
