import Swal from 'sweetalert2';
import { $t } from '../i18n/index.js';

// หัวข้อของ SweetAlert2 แสดงเป็น HTML — หัวข้อหลายที่มีชื่อทริป/ลูกค้า/ที่พักที่คนอื่นพิมพ์มา
// จึงส่งเป็น titleText (ข้อความล้วน) เสมอ ใครต้องการ HTML ให้ใส่ใน `html` แล้ว escape เอง (lib/html.js)
const base = Swal.mixin({
  customClass: {
    popup:         'swal-popup',
    confirmButton: 'swal-btn-confirm',
    cancelButton:  'swal-btn-cancel',
    title:         'swal-title',
    htmlContainer: 'swal-html',
  },
  buttonsStyling: false,
  reverseButtons: true,
});

export function useSwal() {
  function confirm({ title = $t('ยืนยันการดำเนินการ?'), text = '', icon = 'question', confirmText = $t('ยืนยัน'), cancelText = $t('ยกเลิก'), ...options } = {}) {
    return base.fire({
      titleText: title,
      text,
      icon: options.imageUrl ? null : icon,
      showCancelButton: true,
      confirmButtonText: confirmText,
      cancelButtonText: cancelText,
      ...options,
    });
  }

  function alert({ title = '', text = '', icon = 'info', confirmText = $t('ตกลง') } = {}) {
    return base.fire({ titleText: title, text, icon, confirmButtonText: confirmText });
  }

  function success(title = $t('สำเร็จ!'), text = '') {
    return base.fire({ titleText: title, text, icon: 'success', confirmButtonText: $t('ตกลง') });
  }

  function error(title = $t('เกิดข้อผิดพลาด'), text = '') {
    return base.fire({ titleText: title, text, icon: 'error', confirmButtonText: $t('ตกลง') });
  }

  function warning(title = $t('คำเตือน'), text = '') {
    return base.fire({ titleText: title, text, icon: 'warning', confirmButtonText: $t('ตกลง') });
  }

  return { confirm, alert, success, error, warning };
}

export default useSwal;
