'use client';

import { useEffect, useState } from 'react';
import { authErrorText } from './authErrors';
import styles from './authForm.module.css';
import { CAPTCHA_MISSING, useCaptcha } from './useCaptcha';

const WAIT = 60;

/** Nút gửi lại thư ở màn "Kiểm tra hộp thư": chờ 60 giây giữa hai lần, mỗi lần cần mã CAPTCHA mới. */
export default function ResendMail({ send }: { send: (captchaToken?: string) => Promise<unknown> }) {
  const [left, setLeft] = useState(WAIT);
  const [message, setMessage] = useState('');
  const [sending, setSending] = useState(false);
  const captcha = useCaptcha();

  useEffect(() => {
    if (left <= 0) return;
    const timer = setTimeout(() => setLeft(left - 1), 1000);
    return () => clearTimeout(timer);
  }, [left]);

  async function resend() {
    if (captcha.missing) return setMessage(CAPTCHA_MISSING);
    setSending(true);
    setMessage('');
    try {
      await send(captcha.token);
      setMessage('Đã gửi lại thư.');
      setLeft(WAIT);
    } catch (error) {
      setMessage(authErrorText(error));
      setLeft((error as { retry_after?: number }).retry_after ?? 0);
    } finally {
      setSending(false);
      captcha.reset();
    }
  }

  return (
    <>
      {message && <p className={styles.notice} role="status">{message}</p>}
      {captcha.widget}
      <button className={`${styles.btn} ${styles.full}`} type="button" onClick={resend} disabled={sending || left > 0}>
        {left > 0 ? `Gửi lại thư (còn ${left} giây)` : 'Gửi lại thư'}
      </button>
    </>
  );
}
