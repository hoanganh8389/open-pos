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
   * Khách này có phải KHÁCH LẺ không.
   *
   * Có mã số thuế ⇒ không phải khách lẻ, dù tên là gì.
   * Còn lại: tên rỗng hoặc trùng một nhãn mặc định thì là khách lẻ.
   * Khách khai tên thật ⇒ giữ nguyên tên họ.
   *
   * @param {string} name    Tên khách
   * @param {string} taxCode Mã số thuế
   * @returns {boolean}
   */
  w.tgsIsRetailBuyer = function (name, taxCode) {
    if (String(taxCode || '').trim() !== '') {
      return false;
    }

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
   * Tên người mua để HIỂN THỊ: khách lẻ ra nhãn chung, còn lại giữ nguyên.
   *
   * @param {string} name    Tên khách
   * @param {string} taxCode Mã số thuế
   * @param {string} [fallbackValue] Giá trị dùng khi không phải khách lẻ
   *                                 (VD tên đơn vị thay cho tên người mua)
   * @returns {string}
   */
  w.tgsBuyerDisplayName = function (name, taxCode, fallbackValue) {
    if (w.tgsIsRetailBuyer(name, taxCode)) {
      return w.TGS_RETAIL_BUYER_LABEL;
    }

    return String(
      (arguments.length > 2 ? fallbackValue : name) || ''
    );
  };
})(window);
