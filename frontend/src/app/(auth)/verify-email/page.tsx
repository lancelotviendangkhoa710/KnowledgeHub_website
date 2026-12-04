'use client';

import Link from 'next/link';
import { FormEvent, useCallback, useEffect, useRef, useState } from 'react';
import { authErrorText } from '@/components/auth/authErrors';
import AuthShell from '@/components/auth/AuthShell';
import styles from '@/components/auth/authForm.module.css';
import { CAPTCHA_MISSING, useCaptcha } from '@/components/auth/useCaptcha';
import { resendVerification, VerifyLink, verifyEmail } from '@/lib/authEmail';

type View = 'checking' | 'ok' | 'already' | 'expired' | 'resent' | 'failed';

export default function VerifyEmailPage({ searchParams }: { searchParams?: Partial<VerifyLink> }) {
  const { id = '', hash = '', expires = '', signature = '' } = searchParams ?? {};
  const complete = Boolean(id && hash && expires && signature);
  const [view, setView] = useState<View>(complete ? 'checking' : 'expired');
  const [email, setEmail] = useState('');
  const [message, setMessage] = useState('');
  const captcha = useCaptcha();
  const started = useRef(false);

  const verify = useCallback(() => {
    setView('checking');
    setMessage('');
    verifyEmail({ id, hash, expires, signature }).then(
      ({ data }) => setView(data.result === 'already_verified' ? 'already' : 'ok'),
      (error: { code?: string; errors?: object }) => {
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
          <h1>Đang xác thực email</h1>
          <p className={styles.lead}>Vui lòng đợi trong giây lát.</p>
        </div>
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
