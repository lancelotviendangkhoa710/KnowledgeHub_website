'use client';

import Link from 'next/link';
import { ChangeEvent, FormEvent, useState } from 'react';
import { registerErrorText, registerFieldError } from '@/components/auth/authErrors';
import GoogleButton from '@/components/auth/GoogleButton';
import AuthShell from '@/components/auth/AuthShell';
import ResendMail from '@/components/auth/ResendMail';
import { CAPTCHA_MISSING, useCaptcha } from '@/components/auth/useCaptcha';
import styles from '@/components/auth/authForm.module.css';
import { register } from '@/lib/auth';
import { resendVerification } from '@/lib/authEmail';

type FieldErrors = Record<string, string[]>;

export default function RegisterPage() {
  const [form, setForm] = useState({ name: '', email: '', password: '', password_confirmation: '' });
  const [errors, setErrors] = useState<FieldErrors>({});
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [sentTo, setSentTo] = useState('');
  const captcha = useCaptcha();

  const setField = (key: keyof typeof form) => (event: ChangeEvent<HTMLInputElement>) =>
    setForm((current) => ({ ...current, [key]: event.target.value }));

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setErrors({});
    setMessage('');
    if (captcha.missing) return setMessage(CAPTCHA_MISSING);
    setSubmitting(true);

    try {
      const { email } = await register({ ...form, captcha_token: captcha.token });
      setSentTo(email);
      setForm({ name: '', email: '', password: '', password_confirmation: '' });
    } catch (error) {
      const fieldErrors = (error as { errors?: FieldErrors }).errors ?? {};
      setErrors(Object.fromEntries(Object.entries(fieldErrors).map(([key, list]) => [key, [registerFieldError(list[0] ?? '')]])));
      setMessage(registerErrorText(error));
    } finally {
      setSubmitting(false);
      captcha.reset();
    }
  }

  if (sentTo) {
    return (
      <AuthShell>
        <h1>Kiểm tra hộp thư</h1>
        <p className={styles.lead}>Chúng tôi đã gửi thư xác thực tới <b>{sentTo}</b>. Bấm vào liên kết trong thư để kích hoạt tài khoản. Liên kết có hiệu lực trong 60 phút.</p>
        <ResendMail send={(token) => resendVerification(sentTo, token)} />
        <p className={styles.foot}>Không thấy thư? Hãy kiểm tra mục thư rác. Bạn có thể gửi lại sau khi hết thời gian chờ.</p>
        <p className={styles.sw}><Link href="/login">Quay lại đăng nhập</Link></p>
      </AuthShell>
    );
  }

  return (
    <AuthShell>
      <form onSubmit={handleSubmit} noValidate>
        <h1>Tạo tài khoản</h1>
        <p className={styles.lead}>Chỉ mất một phút. Bạn có thể đăng ký bằng email trường.</p>
        {message && <p className={styles.notice} role="status">{message}</p>}
        <div className={styles.field}>
          <label htmlFor="au-name">Họ và tên</label>
          <input id="au-name" name="name" value={form.name} onChange={setField('name')} autoComplete="name" aria-invalid={errors.name?.[0] ? true : undefined} aria-describedby={errors.name?.[0] ? 'au-name-err' : undefined} required />
          {errors.name?.[0] && <small id="au-name-err" className={styles.err}>{errors.name[0]}</small>}
        </div>
        <div className={styles.field}>
          <label htmlFor="au-mail">Email</label>
          <input id="au-mail" name="email" type="email" value={form.email} onChange={setField('email')} autoComplete="email" aria-invalid={errors.email?.[0] ? true : undefined} aria-describedby={errors.email?.[0] ? 'au-mail-err' : undefined} required />
          {errors.email?.[0] && <small id="au-mail-err" className={styles.err}>{errors.email[0]}</small>}
        </div>
        <div className={styles.field}>
          <label htmlFor="au-pass">Mật khẩu</label>
          <input id="au-pass" name="password" type="password" value={form.password} onChange={setField('password')} autoComplete="new-password" aria-invalid={errors.password?.[0] ? true : undefined} aria-describedby={errors.password?.[0] ? 'au-pass-err' : undefined} required />
          {errors.password?.[0] && <small id="au-pass-err" className={styles.err}>{errors.password[0]}</small>}
        </div>
        <div className={styles.field}>
          <label htmlFor="au-pass2">Nhập lại mật khẩu</label>
          <input id="au-pass2" name="password_confirmation" type="password" value={form.password_confirmation} onChange={setField('password_confirmation')} autoComplete="new-password" required />
        </div>
        {captcha.widget}
        <button className={`${styles.btn} ${styles.full}`} type="submit" disabled={submitting}>{submitting ? 'Đang tạo tài khoản...' : 'Tạo tài khoản'}</button>
        <div className={styles.or}>hoặc</div>
        <GoogleButton label="Đăng ký bằng Google" />
        <p className={styles.sw}>Đã có tài khoản? <Link href="/login">Đăng nhập</Link></p>
      </form>
    </AuthShell>
  );
}
