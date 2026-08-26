/**
 * KHÁCH LẺ — MỘT LUẬT DUY NHẤT CHO TOÀN HỆ THỐNG
 * =============================================================================
 *
 * Bán lẻ không lấy thông tin khách thì mọi nơi phải ghi
 * "Bán cho người tiêu dùng": hoá đơn gửi cơ quan thuế, bill in ở quầy, màn xem
 * trước lúc bán, lúc hoàn, và trang tra cứu hoá đơn của khách.
 *
 * "Khách lẻ" chỉ là tên nội bộ của phần mềm, không phải cách kê khai.
 *
 * ⚠️ File này PHẢI khớp luật với PHP:
 *    TGS_Viettel_Invoice_Flow_Service::is_retail_buyer()
 *    TGS_Viettel_Invoice_Flow_Service::RETAIL_BUYER_LABEL
 * Lệch nhau là màn xem trước hiện một đằng, hoá đơn gửi đi một nẻo.
 *
 * Dùng ở: tgs_pos (bill, các màn xem trước) và plugin tra-cuu-hoa-don-dien-tu.
 * Xem tgs_shop_management/docs/quan-ly-thue-suat.md
 */
(function (w) {
  'use strict';

  /** Nhãn ghi trên hoá đơn / bill khi là khách lẻ. */
  w.TGS_RETAIL_BUYER_LABEL = 'Bán cho người tiêu dùng';

  /**
   * Tên này có phải NHÃN NỘI BỘ của phần mềm không (không xét mã số thuế).
   *
   * "Khách lẻ" là cách phần mềm gọi khi chưa lấy thông tin khách — KHÔNG phải
   * tên một con người, nên tuyệt đối không được đi lên hoá đơn.
   *
   * TÁCH RIÊNG KHỎI tgsIsRetailBuyer VÌ HAI CÂU HỎI KHÁC NHAU:
   *
   *   tgsIsRetailBuyer      — "giao dịch này có phải bán lẻ không"
   *                           Có MST ⇒ KHÔNG, vì đã là bán cho đơn vị.
   *   tgsIsPlaceholderName  — "ô tên đang để nhãn nội bộ à"
   *                           Không liên quan MST.
   *
   * Gộp hai câu này làm một chính là lỗi đã gặp: khách đưa mã số thuế công ty
   * nhưng chưa khai tên người mua, hoá đơn gửi lên cơ quan thuế ghi nguyên
   * "Khách lẻ" ở dòng Họ tên người mua hàng.
   *
   * @param {string} name
   * @returns {boolean}
   */
  w.tgsIsPlaceholderBuyerName = function (name) {
    var s = String(name || '').trim();
    if (s === '') {
      return true;
    }

    // Bỏ dấu tiếng Việt để "Khách lẻ" và "khach le" nhận như nhau.
    s = s
      .normalize('NFD')
      .replace(/[̀-ͯ]/g, '')
      .replace(/đ/g, 'd')
      .replace(/Đ/g, 'D')
      .toLowerCase()
      .replace(/\s+/g, ' ');

    return ['khach le', 'khach hang le', 'khach vang lai'].indexOf(s) !== -1;
  };

  /**
   * Giao dịch này có phải BÁN LẺ không.
   *
   * Có mã số thuế ⇒ không phải bán lẻ, dù tên là gì — dùng để quyết định dòng
   * TÊN ĐƠN VỊ trên hoá đơn (có MST thì phải ghi tên công ty thật).
   *
   * Còn dòng HỌ TÊN NGƯỜI MUA thì xét bằng tgsIsPlaceholderBuyerName().
   *
   * @param {string} name    Tên khách
   * @param {string} taxCode Mã số thuế
   * @returns {boolean}
   */
  w.tgsIsRetailBuyer = function (name, taxCode) {
    if (String(taxCode || '').trim() !== '') {
      return false;
    }

    return w.tgsIsPlaceholderBuyerName(name);
  };

  /**
   * Tên người mua để HIỂN THỊ: khách lẻ ra nhãn chung, còn lại giữ nguyên.
   *
   * @param {string} name    Tên khách
   * @param {string} taxCode Mã số thuế
   * @param {string} [fallbackValue] Giá trị dùng khi không phải khách lẻ
   *                                 (VD tên đơn vị thay cho tên người mua)
   * @returns {string}
   */
  w.tgsBuyerDisplayName = function (name, taxCode, fallbackValue) {
    /*
     * Xét theo NHÃN, không theo mã số thuế: "Khách lẻ" không phải tên người,
     * nên dù khách có đưa mã số thuế thì dòng họ tên người mua vẫn không được
     * ghi như vậy.
     */
    if (w.tgsIsPlaceholderBuyerName(name)) {
      return w.TGS_RETAIL_BUYER_LABEL;
    }

    return String(
      (arguments.length > 2 ? fallbackValue : name) || ''
    );
  };
})(window);
