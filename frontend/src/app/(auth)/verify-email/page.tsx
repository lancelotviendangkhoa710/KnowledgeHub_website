'use client';

import Link from 'next/link';
import { FormEvent, useCallback, useEffect, useRef, useState } from 'react';
import { authErrorText } from '@/components/auth/authErrors';
import AuthShell from '@/components/auth/AuthShell';
import styles from '@/components/auth/authForm.module.css';
import { CAPTCHA_MISSING, useCaptcha } from '@/components/auth/useCaptcha';
import { resendVerification, VerifyLink, verifyEmail } from '@/lib/authEmail';

type View = 'checking' | 'password' | 'ok' | 'already' | 'expired' | 'resent' | 'failed';

export default function VerifyEmailPage({ searchParams }: { searchParams?: Partial<VerifyLink> }) {
  const { id = '', hash = '', expires = '', signature = '' } = searchParams ?? {};
  const complete = Boolean(id && hash && expires && signature);
  const [view, setView] = useState<View>(complete ? 'checking' : 'expired');
  const [email, setEmail] = useState('');
  const [message, setMessage] = useState('');
  const [account, setAccount] = useState('');
  const [password, setPassword] = useState('');
  const [wrong, setWrong] = useState(false);
  const [locked, setLocked] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const captcha = useCaptcha();
  const started = useRef(false);

  const verify = useCallback(() => {
    setView('checking');
    setMessage('');
    verifyEmail({ id, hash, expires, signature }).then(
      ({ data }) => setView(data.result === 'already_verified' ? 'already' : 'ok'),
      (error: { code?: string; email?: string; errors?: object }) => {
        if (error.code === 'password_required') {
          setAccount(error.email ?? '');
          return setView('password');
        }
        if (error.code === 'link_expired' || error.code === 'link_invalid' || error.errors) return setView('expired');
        setMessage(authErrorText(error));
        setView('failed');
      },
    );
  }, [id, hash, expires, signature]);

  useEffect(() => {
    // Chế độ phát triển chạy effect hai lần; chỉ gọi xác thực một lần.
    if (!complete || started.current) return;
    started.current = true;
    verify();
  }, [complete, verify]);

  async function handlePassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!password) return document.getElementById('vf-pass')?.focus();
    setMessage('');
    setWrong(false);
    setSubmitting(true);
    try {
      const { data } = await verifyEmail({ id, hash, expires, signature, password });
      setView(data.result === 'already_verified' ? 'already' : 'ok');
    } catch (error) {
      const { code, retry_after } = error as { code?: string; retry_after?: number };
      if (code === 'link_expired' || code === 'link_invalid') return setView('expired');
      setMessage(authErrorText(error));
      setWrong(code === 'wrong_password');
      if (code === 'too_many_attempts') {
        setLocked(true);
        setTimeout(() => setLocked(false), (retry_after ?? 900) * 1000);
      }
    } finally {
      setPassword('');
      setSubmitting(false);
    }
  }

  async function handleResend(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setMessage('');
    if (!email.trim()) return setMessage('Vui lòng nhập email.');
    if (captcha.missing) return setMessage(CAPTCHA_MISSING);
    try {
      await resendVerification(email.trim(), captcha.token);
      setView('resent');
    } catch (error) {
      setMessage((error as { errors?: object }).errors ? 'Email không hợp lệ.' : authErrorText(error));
    } finally {
      captcha.reset();
    }
  }

  return (
    <AuthShell>
      {view === 'checking' && (
        <div role="status">
          <h1>Đang kiểm tra liên kết</h1>
          <p className={styles.lead}>Vui lòng đợi trong giây lát.</p>
        </div>
      )}
      {view === 'password' && (
        <form onSubmit={handlePassword} noValidate>
          <h1>Xác thực email</h1>
          <p className={styles.lead}>Nhập mật khẩu bạn đã đặt khi đăng ký tài khoản <b>{account}</b> để xác nhận bạn là chủ tài khoản này.</p>
          {message && <p id="vf-error" className={styles.error} role="alert">{message}</p>}
          <div className={styles.field}>
            <label htmlFor="vf-pass">Mật khẩu đã đặt khi đăng ký</label>
            <input id="vf-pass" type="password" value={password} onChange={(event) => setPassword(event.target.value)} autoComplete="current-password" aria-invalid={wrong || undefined} aria-describedby={message ? 'vf-error' : undefined} required />
          </div>
          <button className={`${styles.btn} ${styles.full}`} type="submit" disabled={submitting || locked}>{submitting ? 'Đang xác thực...' : 'Xác thực email'}</button>
          <p className={styles.sw}>Quên mật khẩu, hoặc bạn không tạo tài khoản này? <Link href="/forgot-password">Đặt lại mật khẩu</Link></p>
        </form>
      )}
      {(view === 'ok' || view === 'already') && (
        <div role="status">
          <h1>{view === 'ok' ? 'Email đã được xác thực' : 'Email đã được xác thực trước đó'}</h1>
          {/* Không nói "đã kích hoạt": tài khoản bị khóa vẫn xác thực được nhưng không được mở. */}
          <p className={styles.lead}>{view === 'ok' ? 'Bạn có thể đăng nhập ngay.' : 'Bạn không cần làm gì thêm. Hãy đăng nhập để tiếp tục.'}</p>
          <Link className={`${styles.btn} ${styles.full}`} href="/login">Đăng nhập</Link>
        </div>
      )}
      {view === 'failed' && (
        <div>
          <h1>Chưa xác thực được email</h1>
          <p className={styles.error} role="alert">{message}</p>
          <button type="button" className={`${styles.btn} ${styles.full}`} onClick={verify}>Thử lại</button>
        </div>
      )}
      {view === 'expired' && (
        <form onSubmit={handleResend} noValidate>
          <h1>Liên kết xác thực không còn hiệu lực</h1>
          <p className={styles.lead}>Liên kết đã hết hạn hoặc không đúng. Nhập email để nhận thư xác thực mới.</p>
          {message && <p className={styles.error} role="alert">{message}</p>}
          <div className={styles.field}>
            <label htmlFor="vf-mail">Email</label>
            <input id="vf-mail" type="email" value={email} onChange={(event) => setEmail(event.target.value)} autoComplete="email" required />
          </div>
          {captcha.widget}
          <button className={`${styles.btn} ${styles.full}`} type="submit">Gửi thư xác thực mới</button>
          <p className={styles.sw}><Link href="/login">Quay lại đăng nhập</Link></p>
        </form>
      )}
      {view === 'resent' && (
        <div role="status">
          <h1>Đã gửi thư mới</h1>
          <p className={styles.lead}>Nếu <b>{email}</b> chưa được xác thực, bạn sẽ nhận được thư xác thực mới trong vài phút. Liên kết có hiệu lực trong 60 phút.</p>
          <Link className={`${styles.btn} ${styles.ghost} ${styles.full}`} href="/login">Quay lại đăng nhập</Link>
        </div>
      )}
    </AuthShell>
  );
}
