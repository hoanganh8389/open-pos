/**
 * GOM SỰ KIỆN Ở TRÌNH DUYỆT RỒI GỬI THEO LÔ.
 *
 * ── VÌ SAO PHẢI CÓ ──────────────────────────────────────────────────────────
 *
 * Tìm sản phẩm giờ chạy hoàn toàn trong RAM (pos-product-simple-search) —
 * không còn gọi server nữa, nên hook PHP `wp_ajax_tgs_pos_search_products`
 * gần như không bao giờ chạy. Đó là lý do nhật ký mất hẳn sự kiện tìm hàng.
 *
 * Muốn biết nhân viên gõ gì thì chỉ còn cách ghi từ phía trình duyệt. Nhưng
 * tìm hàng là thao tác NÓNG NHẤT của cả ca bán — mỗi lần gõ một phím là một
 * lần tìm. Ghi log kiểu gọi mạng từng lần là tự tay làm chậm đúng chỗ không
 * được phép chậm.
 *
 * ── BỐN CHỐT ĐỂ KHÔNG ĐỘNG VÀO TỐC ĐỘ ───────────────────────────────────────
 *
 *   1. GOM VÀO BỘ ĐỆM. push() chỉ đẩy vào mảng rồi trả về ngay. Không mạng,
 *      không await, không đọc DOM.
 *   2. GỬI LÚC MÁY RẢNH. requestIdleCallback — trình duyệt tự xếp vào khe
 *      trống, không tranh với gõ phím và vẽ lại danh sách.
 *   3. GỬI BẰNG sendBeacon. Trình duyệt gửi ngầm, không có phản hồi để chờ,
 *      không giữ kết nối, đóng tab vẫn gửi xong.
 *   4. HỎNG THÌ IM. Mọi thứ bọc trong try/catch, lỗi thì bỏ luôn dòng log.
 *      Không bao giờ để việc thống kê làm hỏng việc bán hàng.
 *
 * ── GỘP TIỀN TỐ KHI GÕ ──────────────────────────────────────────────────────
 *
 * Gõ "bimbosan" sinh ra 8 lần tìm: b, bi, bim… Ghi hết thì bảng thống kê ngập
 * tiền tố vô nghĩa, và con số "từ khoá hay gõ nhất" sẽ luôn là một chữ cái.
 * Nên giữ lại truy vấn CUỐI của một mạch gõ: truy vấn mới mà nối dài truy vấn
 * đang chờ thì thay thế nó, chứ không ghi thêm dòng mới.
 */

(function () {
  "use strict";

  var ENDPOINT_ACTION = "tgs_pos_log_activity_batch";

  /** Gửi khi đủ ngần này dòng, khỏi phải đợi hết thời gian rảnh */
  var MAX_BUFFER = 20;

  /** Bộ đệm to quá thì bỏ bớt — thống kê không đáng để ngốn bộ nhớ của quầy */
  var HARD_CAP = 200;

  /** Chờ ngần này ms không gõ thêm mới tính là "gõ xong" */
  var SEARCH_SETTLE_MS = 1200;

  /** Nghỉ ngần này thì đẩy nốt bộ đệm đi */
  var IDLE_FLUSH_MS = 5000;

  var buffer = [];
  var idleTimer = null;
  var flushHandle = null;

  /* Truy vấn đang chờ chốt — xem phần "gộp tiền tố" ở đầu file */
  var pending = null;
  var pendingTimer = null;

  function config() {
    return window.posTailwindConfig || window.posCommonConfig || {};
  }

  function ajaxUrl() {
    return config().ajaxUrl || "/wp-admin/admin-ajax.php";
  }

  /**
   * Nonce của điểm nhận log.
   *
   * POS phát HAI nonce khác nhau: `nonce` (hành động 'tmd_pos_nonce', hầu hết
   * AJAX dùng cái này) và `tgsNonce` (hành động 'tgs_pos_nonce', vài endpoint
   * riêng). Lấy nhầm thì check_ajax_referer trả false, mà điểm nhận lại luôn
   * đáp 204 rỗng — hỏng hoàn toàn im lặng, không dòng log nào, không lỗi nào.
   * Đã dính đúng một lần như thế.
   *
   * Điểm nhận (class-tgs-pos-ajax-activity-beacon.php) kiểm 'tmd_pos_nonce',
   * nên phải lấy `nonce` TRƯỚC.
   */
  function nonce() {
    return config().nonce || config().tgsNonce || "";
  }

  /* ── Gửi đi ────────────────────────────────────────────────────────── */

  function flush() {
    if (!buffer.length) {
      return;
    }

    var batch = buffer;
    buffer = [];

    try {
      var fd = new FormData();
      fd.append("action", ENDPOINT_ACTION);
      fd.append("nonce", nonce());
      fd.append("events", JSON.stringify(batch));

      /*
       * sendBeacon là đường chính: trình duyệt nhận rồi tự gửi ngầm, hàm này
       * trả về ngay lập tức. Nó cũng là đường DUY NHẤT còn gửi được khi tab
       * đang bị đóng.
       */
      if (navigator.sendBeacon && navigator.sendBeacon(ajaxUrl(), fd)) {
        return;
      }

      // Trình duyệt cũ: fetch keepalive, vẫn không chờ phản hồi
      if (window.fetch) {
        fetch(ajaxUrl(), {
          method: "POST",
          body: fd,
          credentials: "same-origin",
          keepalive: true,
        }).catch(function () {});
      }
    } catch (e) {
      /* Mất mấy dòng thống kê không sao. Làm treo quầy mới là chuyện lớn. */
    }
  }

  /** Xếp lịch gửi vào lúc máy rảnh, không tranh với gõ phím */
  function scheduleFlush() {
    if (flushHandle !== null) {
      return;
    }

    var run = function () {
      flushHandle = null;
      flush();
    };

    if (window.requestIdleCallback) {
      flushHandle = window.requestIdleCallback(run, { timeout: 2000 });
    } else {
      flushHandle = window.setTimeout(run, 800);
    }
  }

  function resetIdleTimer() {
    window.clearTimeout(idleTimer);
    idleTimer = window.setTimeout(flush, IDLE_FLUSH_MS);
  }

  /* ── Ghi một sự kiện ───────────────────────────────────────────────── */

  function push(action, data) {
    try {
      if (!action) {
        return;
      }

      if (buffer.length >= HARD_CAP) {
        buffer.shift();
      }

      buffer.push({
        action: String(action),
        at: Math.floor(Date.now() / 1000),
        data: data && typeof data === "object" ? data : {},
      });

      if (buffer.length >= MAX_BUFFER) {
        flush();
        return;
      }

      scheduleFlush();
      resetIdleTimer();
    } catch (e) {
      /* im lặng */
    }
  }

  /* ── Tìm sản phẩm ──────────────────────────────────────────────────── */

  /** Đẩy truy vấn đang chờ vào bộ đệm */
  function commitPending() {
    window.clearTimeout(pendingTimer);
    pendingTimer = null;

    if (!pending) {
      return;
    }

    var row = pending;
    pending = null;

    push("product_search", {
      term: row.term,
      results: row.results,
      // Có chọn được hàng từ lần tìm này không — thước đo tìm có ra việc hay không
      picked: row.picked ? 1 : 0,
    });
  }

  /**
   * Ghi nhận một lần tìm sản phẩm.
   *
   * Gọi sau khi đã có kết quả, và gọi thoải mái mỗi lần gõ — hàm này tự gộp
   * tiền tố nên chỉ đúng truy vấn cuối của một mạch gõ được ghi lại.
   */
  function recordSearch(term, resultCount) {
    try {
      var q = String(term || "").trim();
      if (q.length < 2) {
        return;
      }

      /*
       * Truy vấn mới nối dài truy vấn đang chờ (gõ tiếp), hoặc ngược lại
       * (xoá bớt) — cùng một mạch gõ, thay chỗ chứ đừng ghi thêm dòng.
       */
      if (pending) {
        var cu = pending.term.toLowerCase();
        var moi = q.toLowerCase();
        var cungMach = moi.indexOf(cu) === 0 || cu.indexOf(moi) === 0;

        if (!cungMach) {
          commitPending();
        }
      }

      pending = {
        term: q,
        results: Number(resultCount) || 0,
        picked: pending && pending.picked ? 1 : 0,
      };

      window.clearTimeout(pendingTimer);
      pendingTimer = window.setTimeout(commitPending, SEARCH_SETTLE_MS);
    } catch (e) {
      /* im lặng */
    }
  }

  /**
   * Nhân viên đã chọn được hàng từ lần tìm đang chờ.
   *
   * Đây mới là con số trả lời "tìm kiếm có ra việc không": gõ nhiều mà không
   * chọn được gì nghĩa là tìm không ra thứ cần.
   */
  function markSearchPicked() {
    try {
      if (pending) {
        pending.picked = 1;
        commitPending();
      }
    } catch (e) {
      /* im lặng */
    }
  }

  /* ── Đóng tab / chuyển tab thì đẩy nốt ─────────────────────────────── */

  function flushAll() {
    commitPending();
    flush();
  }

  document.addEventListener("visibilitychange", function () {
    if (document.visibilityState === "hidden") {
      flushAll();
    }
  });

  window.addEventListener("pagehide", flushAll);

  window.tgsPosActivity = {
    push: push,
    recordSearch: recordSearch,
    markSearchPicked: markSearchPicked,
    flush: flushAll,
  };
})();
