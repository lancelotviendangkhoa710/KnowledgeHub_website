'use client';

import Link from 'next/link';
import { FormEvent, useEffect, useState } from 'react';
import { authErrorText, registerFieldError } from '@/components/auth/authErrors';
import AuthShell from '@/components/auth/AuthShell';
import styles from '@/components/auth/authForm.module.css';
import { checkResetLink, resetPassword } from '@/lib/authEmail';

type View = 'checking' | 'form' | 'done' | 'expired';

export default function ResetPasswordPage({ searchParams }: { searchParams?: { token?: string; email?: string } }) {
  const token = searchParams?.token ?? '';
  const email = searchParams?.email ?? '';
  const [view, setView] = useState<View>(token && email ? 'checking' : 'expired');
  const [password, setPassword] = useState('');
  const [repeat, setRepeat] = useState('');
  const [touched, setTouched] = useState({ password: false, repeat: false });
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    if (!token || !email) return;
    checkResetLink({ token, email }).then(
      () => setView('form'),
      // Lỗi khác (mạng, giới hạn) vẫn cho nhập: máy chủ kiểm lại khi gửi.
      (error: { code?: string }) => setView(error.code === 'link_expired' ? 'expired' : 'form'),
    );
  }, [token, email]);

  const weak = password.length < 8;
  const mismatch = password !== repeat;

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMessage('');
    setTouched({ password: true, repeat: true });
    if (weak || mismatch) return;
    setSubmitting(true);
    try {
      await resetPassword({ token, email, password, password_confirmation: repeat });
      setView('done');
    } catch (error) {
      const { code, errors } = error as { code?: string; errors?: Record<string, string[]> };
      if (code === 'link_expired') setView('expired');
      else setMessage(errors?.password?.[0] ? registerFieldError(errors.password[0]) : authErrorText(error));
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <AuthShell>
      {view === 'checking' && (
        <div role="status">
          <h1>Đặt lại mật khẩu</h1>
          <p className={styles.lead}>Vui lòng đợi trong giây lát.</p>
        </div>
      )}
      {view === 'form' && (
        <form onSubmit={handleSubmit} noValidate>
          <h1>Đặt lại mật khẩu</h1>
          <p className={styles.lead}>Nhập mật khẩu mới cho <b>{email}</b>.</p>
          {message && <p className={styles.error} role="alert">{message}</p>}
          <div className={styles.field}>
            <label htmlFor="rs-p1">Mật khẩu mới</label>
            <input id="rs-p1" type="password" value={password} onChange={(event) => setPassword(event.target.value)} onBlur={() => setTouched((t) => ({ ...t, password: true }))} autoComplete="new-password" aria-invalid={(touched.password && weak) || undefined} aria-describedby="rs-h1" required />
            <small id="rs-h1" className={touched.password && weak ? styles.err : undefined}>Ít nhất 8 ký tự.</small>
          </div>
          <div className={styles.field}>
            <label htmlFor="rs-p2">Nhập lại mật khẩu mới</label>
            <input id="rs-p2" type="password" value={repeat} onChange={(event) => setRepeat(event.target.value)} onBlur={() => setTouched((t) => ({ ...t, repeat: true }))} autoComplete="new-password" aria-invalid={(touched.repeat && mismatch) || undefined} aria-describedby={touched.repeat && mismatch ? 'rs-h2' : undefined} required />
            {touched.repeat && mismatch && <small id="rs-h2" className={styles.err}>Hai mật khẩu chưa khớp.</small>}
          </div>
          <button className={`${styles.btn} ${styles.full}`} type="submit" disabled={submitting}>{submitting ? 'Đang đổi...' : 'Đổi mật khẩu'}</button>
        </form>
      )}
      {view === 'done' && (
        <div role="status">
          <h1>Đã đổi mật khẩu</h1>
          <p className={styles.lead}>Bạn có thể đăng nhập bằng mật khẩu mới. Các thiết bị khác đang đăng nhập tài khoản này đã được đăng xuất.</p>
          <Link className={`${styles.btn} ${styles.full}`} href="/login">Đăng nhập</Link>
        </div>
      )}
      {view === 'expired' && (
        <div>
          <h1>Liên kết không còn hiệu lực</h1>
          <p className={styles.lead}>Liên kết đặt lại mật khẩu đã hết hạn hoặc đã được dùng. Hãy yêu cầu một liên kết mới.</p>
          <Link className={`${styles.btn} ${styles.full}`} href="/forgot-password">Yêu cầu liên kết mới</Link>
        </div>
      )}
    </AuthShell>
  );
}
