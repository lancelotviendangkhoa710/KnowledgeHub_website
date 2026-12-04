// Chỉ đổi chữ hiển thị: nhận biết lỗi theo trạng thái và nội dung tiếng Anh của Laravel, không đổi mã lỗi hay logic.
export const GENERIC_ERROR = 'Không thực hiện được, hãy thử lại sau.';

type ApiError = { status?: number; code?: string; retry_after?: number; message?: string; errors?: Record<string, string[]> };

/** Câu tiếng Việt cho mã lỗi của các API xác thực (AUTH-09). */
export function authErrorText(error: unknown): string {
  const e = error as ApiError;
  const wait = e.retry_after ?? 60;
  switch (e.code) {
    case 'captcha_failed': return 'CAPTCHA không hợp lệ hoặc đã hết hạn. Hãy xác nhận lại.';
    case 'captcha_unavailable': return 'Chưa kiểm tra được CAPTCHA. Vui lòng thử lại sau.';
    case 'captcha_required': return 'Bạn đã nhập sai nhiều lần. Hãy xác nhận CAPTCHA để tiếp tục.';
    case 'email_not_verified': return 'Email này chưa được xác thực. Hãy mở thư xác thực để kích hoạt tài khoản.';
    case 'too_many_attempts': return `Bạn thử quá nhiều lần. Hãy đợi ${Math.ceil(wait / 60)} phút rồi thử lại.`;
    case 'wrong_password': return 'Mật khẩu không đúng. Hãy nhập lại mật khẩu bạn đã đặt khi đăng ký.';
    case 'resend_cooldown': return `Vui lòng đợi ${wait} giây rồi gửi lại.`;
    default: return GENERIC_ERROR;
  }
}

/** True when the API refused the email or password (not a network, throttle or Google error). */
export function isCredentialError(error: unknown): boolean {
  const e = error as ApiError;
  if (e.code) return false;
  return e.status === 401 || e.status === 422 || Boolean(e.errors?.email);
}

export function loginErrorText(error: unknown): string {
  const e = error as ApiError;
  if (e.code) return authErrorText(error);
  if (isCredentialError(error)) return 'Email hoặc mật khẩu không đúng.';
  if (e.status === 429) return 'Thử quá nhiều lần. Vui lòng đợi một phút rồi thử lại.';
  return GENERIC_ERROR;
}

const RULES: [RegExp, string][] = [
  [/already been taken|already (in use|exists)/i, 'Email này đã được sử dụng.'],
  [/domain|not allowed|not approved/i, 'Tên miền email này không được phép đăng ký.'],
  [/confirmation does not match|do(es)? not match/i, 'Mật khẩu nhập lại không khớp.'],
  [/at least 8|min(imum)? .*8|too short/i, 'Mật khẩu phải có ít nhất 8 ký tự.'],
  [/required/i, 'Vui lòng điền thông tin này.'],
  [/valid email/i, 'Email không hợp lệ.'],
  [/may not be greater|must not be greater/i, 'Giá trị quá dài.'],
];

/** Một câu tiếng Việt cho lỗi của một ô; lỗi chưa biết thì dùng câu chung. */
export function registerFieldError(message: string): string {
  return RULES.find(([re]) => re.test(message))?.[1] ?? GENERIC_ERROR;
}

export function registerErrorText(error: unknown): string {
  const e = error as ApiError;
  if (e.code) return authErrorText(error);
  if (e.status === 429) return 'Thử quá nhiều lần. Vui lòng đợi một phút rồi thử lại.';
  return e.errors ? 'Vui lòng kiểm tra lại các ô bên dưới.' : GENERIC_ERROR;
}
