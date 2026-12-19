'use client';

import Link from 'next/link';
import { useParams } from 'next/navigation';
import { useEffect, useRef, useState } from 'react';
import authStyles from '@/components/auth/authForm.module.css';
import RoadmapDetailView from '@/components/profile/RoadmapDetailView';
import p from '@/components/profile/profile.module.css';
import s from '@/components/profile/roadmapDetail.module.css';
import { subscribeCurrentUser } from '@/lib/auth';
import { getAccessToken } from '@/lib/authToken';
import { roadmapClient } from '@/lib/roadmapClient';
import type { LearningRoadmap } from '@/types/learning';

type State =
  | { kind: 'loading' }
  | { kind: 'signed-out' }
  | { kind: 'not-found' }
  | { kind: 'error' }
  | { kind: 'ready'; roadmap: LearningRoadmap };

/** RMR-06: chi tiết một lộ trình, dùng GET /api/learning/roadmaps/{id} sẵn có. */
export default function RoadmapDetailPage() {
  const params = useParams<{ id: string }>();
  const id = params?.id ?? '';
  const [state, setState] = useState<State>({ kind: 'loading' });
  const [attempt, setAttempt] = useState(0);
  const lastSessionRef = useRef<string | null>(null);
  const lastFocusRefreshRef = useRef(0);

  // Đăng xuất hoặc đổi tài khoản (cùng tab qua kho auth, tab khác qua sự kiện storage): tải lại theo phiên mới.
  useEffect(() => {
    const onSessionChange = () => setAttempt((value) => value + 1);
    const unsubscribe = subscribeCurrentUser(onSessionChange);
    const onStorage = (event: StorageEvent) => { if (event.key === null || event.key === 'kh_signed_in') onSessionChange(); };
    window.addEventListener('storage', onStorage);
    return () => { unsubscribe(); window.removeEventListener('storage', onStorage); };
  }, []);

  useEffect(() => {
    const refresh = () => {
      if (document.visibilityState !== 'visible' || Date.now() - lastFocusRefreshRef.current < 500) return;
      lastFocusRefreshRef.current = Date.now();
      setAttempt((value) => value + 1);
    };
    window.addEventListener('focus', refresh);
    document.addEventListener('visibilitychange', refresh);
    return () => {
      window.removeEventListener('focus', refresh);
      document.removeEventListener('visibilitychange', refresh);
    };
  }, []);

  useEffect(() => {
    let active = true;
    const session = getAccessToken();
    if (!session) {
      lastSessionRef.current = null;
      setState({ kind: 'signed-out' });
      return;
    }
    const sameSession = lastSessionRef.current === session;
    lastSessionRef.current = session;
    setState((current) => sameSession && current.kind === 'ready' && current.roadmap.id === id ? current : { kind: 'loading' });
    roadmapClient.get(id).then((result) => {
      if (active && getAccessToken() === session) setState({ kind: 'ready', roadmap: result.data });
    }).catch((error: { status?: number }) => {
      if (!active || getAccessToken() !== session) return;
      if (error?.status === 401) setState({ kind: 'signed-out' });
      else if (error?.status === 404 || error?.status === 403) setState({ kind: 'not-found' });
      else setState({ kind: 'error' });
    });
    return () => { active = false; };
  }, [id, attempt]);

  if (state.kind === 'ready') {
    // Chỉ nhận cập nhật khi vẫn cùng phiên đăng nhập và cùng lộ trình: thao tác cũ kết thúc sau khi đăng xuất,
    // đổi tài khoản hoặc đổi trang không được đưa dữ liệu cũ trở lại màn hình.
    const session = getAccessToken();
    const roadmapId = state.roadmap.id;
    const accept = (roadmap: LearningRoadmap) => {
      if (!session || getAccessToken() !== session || roadmap.id !== roadmapId) return;
      setState((current) => (current.kind === 'ready' && current.roadmap.id === roadmapId ? { kind: 'ready', roadmap } : current));
    };
    return <RoadmapDetailView roadmap={state.roadmap} onChange={accept} />;
  }

  if (state.kind === 'signed-out') {
    return (
      <div className={authStyles.acct}>
        <h1>Cần đăng nhập</h1>
        <section className={authStyles.panel}>
          <p>Đăng nhập để xem lộ trình của bạn.</p>
          <Link className={authStyles.btn} href={`/login?redirect=${encodeURIComponent(`/learning/my-roadmaps/${id}`)}`}>Đăng nhập</Link>
        </section>
      </div>
    );
  }

  return (
    <div className={s.wrap}>
      <nav className={s.crumbs} aria-label="Đường dẫn">
        <Link href="/account?tab=roadmaps">Hồ sơ</Link>
        <span aria-hidden="true">/</span>
        <Link href="/learning/my-roadmaps">Lộ trình của tôi</Link>
      </nav>
      {state.kind === 'loading' && (
        <>
          <h1 className={s.sr}>Lộ trình</h1>
          <p className={s.state} role="status">Đang tải lộ trình…</p>
        </>
      )}
      {state.kind === 'not-found' && (
        <div className={p.emptyBox}>
          <h1 className={s.stateTitle}>Không tìm thấy lộ trình</h1>
          <p>Lộ trình này không tồn tại hoặc không thuộc tài khoản của bạn.</p>
          <Link className={p.btn} href="/learning/my-roadmaps">Về Lộ trình của tôi</Link>
        </div>
      )}
      {state.kind === 'error' && (
        <>
          <h1 className={s.sr}>Lộ trình</h1>
          <div className={p.errorBox} role="alert">
            <span>Không tải được lộ trình. Hãy kiểm tra kết nối rồi thử lại.</span>
            <button type="button" onClick={() => setAttempt((value) => value + 1)}>Thử lại</button>
          </div>
        </>
      )}
    </div>
  );
}
