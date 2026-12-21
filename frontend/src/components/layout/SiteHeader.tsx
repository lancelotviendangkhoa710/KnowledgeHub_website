'use client';

import { useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { usePathname } from 'next/navigation';
import AuthActions from '@/components/auth/AuthActions';
import Logo from '@/components/layout/Logo';
import ThemeToggle from '@/components/layout/ThemeToggle';
import { getCurrentUser, restoreSession, subscribeCurrentUser, AuthUser } from '@/lib/auth';
import { api } from '@/lib/api';

const STUDIO_PATH = /^\/courses\/(manage|create|agent-create|[^/]+\/versions)/;

// `auth: true` = chỉ hiện khi đã đăng nhập (user có trong kho `auth`; lúc đang khôi phục phiên thì chưa hiện).
const NAV: { href: string; label: string; auth?: boolean; active: (p: string) => boolean }[] = [
  { href: '/courses', label: 'Khóa học', active: (p: string) => p.startsWith('/courses') && !STUDIO_PATH.test(p) },
  { href: '/learning/progress', label: 'Tiến độ học tập', active: (p: string) => p.startsWith('/learning/progress') },
  { href: '/learning/roadmaps', label: 'Lộ trình', active: (p: string) => p.startsWith('/learning') && !p.startsWith('/learning/progress') },
  { href: '/ai/companion', label: 'Trợ lý AI', active: (p: string) => p === '/ai' || p.startsWith('/ai/companion') },
  { href: '/bookmarks', label: 'Đã lưu', active: (p: string) => p.startsWith('/bookmarks'), auth: true },
];

/**
 * Thanh đầu trang: logo, điều hướng chính, lối vào Studio cho contributor/admin, nút sáng tối và tài khoản.
 */
export default function SiteHeader() {
  const [user, setUser] = useState<AuthUser | null>(getCurrentUser);
  const pathname = usePathname() ?? '';
  const recordedVisits = useRef(new Set<string>());
  const pendingVisits = useRef(new Set<string>());

  useEffect(() => {
    setUser(getCurrentUser());
    const unsubscribe = subscribeCurrentUser(() => setUser(getCurrentUser()));
    void restoreSession(); // keeps the session after a page reload (AUTH-06)
    return unsubscribe;
  }, []);

  useEffect(() => {
    if (!user) return;
    const record = () => {
      if (document.visibilityState !== 'visible') return;
      const date = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
      const key = `kh-visit:${user.id}:${date}`;
      if (recordedVisits.current.has(key) || pendingVisits.current.has(key)) return;
      pendingVisits.current.add(key);
      void api.post('/activity/visit', {})
        .then(() => { recordedVisits.current.add(key); })
        .catch(() => { console.warn('Không ghi nhận được lượt truy cập; sẽ thử lại sau.'); })
        .finally(() => { pendingVisits.current.delete(key); });
    };
    record();
    const timer = window.setInterval(record, 60000);
    document.addEventListener('visibilitychange', record);
    return () => { window.clearInterval(timer); document.removeEventListener('visibilitychange', record); };
  }, [user, pathname]);

  const isContributorOrAdmin =
    user?.roles?.includes('contributor') || user?.roles?.includes('admin');

  return (
    <div className="kh-wrap kh-top__inner">
      <Logo />
      <nav className="kh-nav" aria-label="Điều hướng chính">
        {NAV.filter((item) => !item.auth || user).map((item) => (
          <Link key={item.href} href={item.href} aria-current={item.active(pathname) ? 'page' : undefined}>
            {item.label}
          </Link>
        ))}
      </nav>
      <div className="kh-top__right">
        {isContributorOrAdmin && (
          <Link className="kh-studio" href="/courses/manage" aria-current={STUDIO_PATH.test(pathname) ? 'page' : undefined}>
            <svg className="kh-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z" /></svg>
            <span>Studio</span>
          </Link>
        )}
        <ThemeToggle />
        <AuthActions />
      </div>
    </div>
  );
}
