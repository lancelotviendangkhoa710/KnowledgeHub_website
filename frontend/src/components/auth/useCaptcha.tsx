'use client';

import { useCallback, useEffect, useRef, useState } from 'react';
import styles from './authForm.module.css';

const SITE_KEY = process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY ?? '';
const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
export const CAPTCHA_MISSING = 'Chưa xác nhận CAPTCHA. Hãy hoàn tất ô xác nhận rồi thử lại.';

type TurnstileApi = { render: (el: HTMLElement, options: object) => string; remove: (id: string) => void };
declare global {
  interface Window { turnstile?: TurnstileApi }
}

let loading: Promise<void> | null = null;
function loadScript(): Promise<void> {
  loading ??= new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = SCRIPT;
    script.async = true;
    script.onload = () => resolve();
    script.onerror = () => {
      loading = null; // lần sau thử tải lại
      script.remove();
      reject(new Error('turnstile'));
    };
    document.head.appendChild(script);
  });
  return loading;
}

function pageTheme(): 'light' | 'dark' {
  const set = document.documentElement.getAttribute('data-theme');
  if (set === 'light' || set === 'dark') return set;
  return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function Widget({ onToken }: { onToken: (token: string) => void }) {
  const box = useRef<HTMLDivElement>(null);
  const [failed, setFailed] = useState(false);
  const [theme, setTheme] = useState<'light' | 'dark' | null>(null);

  useEffect(() => {
    setTheme(pageTheme());
    const observer = new MutationObserver(() => setTheme(pageTheme()));
    observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
    return () => observer.disconnect();
  }, []);

  useEffect(() => {
    if (!theme) return;
    let id: string | undefined;
    let gone = false;
    onToken('');
    loadScript().then(
      () => {
        if (gone || !box.current || !window.turnstile) return;
        id = window.turnstile.render(box.current, {
          sitekey: SITE_KEY,
          theme,
          language: 'vi',
          callback: onToken,
          'expired-callback': () => onToken(''),
          'error-callback': () => onToken(''),
        });
      },
      () => setFailed(true),
    );
    return () => {
      gone = true;
      if (id) window.turnstile?.remove(id);
    };
  }, [theme, onToken]);

  return (
    <div className={styles.cap}>
      <div ref={box} />
      {failed && <small role="alert">Không tải được ô CAPTCHA. Kiểm tra mạng hoặc trình chặn quảng cáo rồi tải lại trang.</small>}
    </div>
  );
}

/** Ô Turnstile và mã của nó. Mã chỉ dùng một lần: gọi reset() sau mỗi lần gửi. Không có site key thì tắt. */
export function useCaptcha() {
  const [token, setToken] = useState('');
  const [round, setRound] = useState(0);
  const reset = useCallback(() => {
    setToken('');
    setRound((n) => n + 1);
  }, []);

  return {
    token: token || undefined,
    fields: { captcha_token: token || undefined },
    missing: SITE_KEY !== '' && token === '',
    reset,
    widget: SITE_KEY ? <Widget key={round} onToken={setToken} /> : null,
  };
}
