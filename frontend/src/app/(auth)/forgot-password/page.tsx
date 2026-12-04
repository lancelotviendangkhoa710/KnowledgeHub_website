'use client';

import Link from 'next/link';
import { FormEvent, useState } from 'react';
import { authErrorText } from '@/components/auth/authErrors';
import AuthShell from '@/components/auth/AuthShell';
import styles from '@/components/auth/authForm.module.css';
import ResendMail from '@/components/auth/ResendMail';
import { CAPTCHA_MISSING, useCaptcha } from '@/components/auth/useCaptcha';
import { forgotPassword } from '@/lib/authEmail';

export default function ForgotPasswordPage() {
  const [email, setEmail] = useState('');
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [sentTo, setSentTo] = useState('');
  const captcha = useCaptcha();

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMessage('');
    if (!email.trim()) return setMessage('Vui lòng nhập email.');
    if (captcha.missing) return setMessage(CAPTCHA_MISSING);
    setSubmitting(true);
    try {
      await forgotPassword(email.trim(), captcha.token);
      setSentTo(email.trim());
    } catch (error) {
      setMessage((error as { errors?: object }).errors ? 'Email không hợp lệ.' : authErrorText(error));
    } finally {
      setSubmitting(false);
      captcha.reset();
    }
  }

  if (sentTo) {
    return (
      <AuthShell>
        <h1>Kiểm tra hộp thư</h1>
        <p className={styles.lead}>Nếu <b>{sentTo}</b> đã đăng ký, bạn sẽ nhận được thư hướng dẫn đặt lại mật khẩu trong vài phút. Liên kết có hiệu lực trong 60 phút và chỉ dùng được một lần.</p>
        <ResendMail send={(token) => forgotPassword(sentTo, token)} />
        <p className={styles.foot}>Không thấy thư? Hãy kiểm tra mục thư rác.</p>
        <p className={styles.sw}><Link href="/login">Quay lại đăng nhập</Link></p>
      </AuthShell>
    );
  }

  return (
    <AuthShell>
      <form onSubmit={handleSubmit} noValidate>
        <h1>Quên mật khẩu</h1>
        <p className={styles.lead}>Nhập email bạn đã đăng ký. Chúng tôi sẽ gửi liên kết để đặt lại mật khẩu.</p>
        {message && <p id="fg-error" className={styles.error} role="alert">{message}</p>}
        <div className={styles.field}>
          <label htmlFor="fg-mail">Email</label>
          <input id="fg-mail" type="email" value={email} onChange={(event) => setEmail(event.target.value)} autoComplete="email" aria-describedby={message ? 'fg-error' : undefined} required />
        </div>
        {captcha.widget}
        <button className={`${styles.btn} ${styles.full}`} type="submit" disabled={submitting}>{submitting ? 'Đang gửi...' : 'Gửi liên kết đặt lại'}</button>
        <p className={styles.sw}><Link href="/login">Quay lại đăng nhập</Link></p>
      </form>
    </AuthShell>
  );
}
