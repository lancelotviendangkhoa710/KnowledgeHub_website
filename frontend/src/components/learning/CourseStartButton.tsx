'use client';
import { useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { getAccessToken } from '@/lib/authToken';
import { probeSession } from '@/lib/auth';
import { studyProgressClient } from '@/lib/studyProgressClient';
export default function CourseStartButton({ articleId }: { articleId: string }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [started, setStarted] = useState(false);
  const [error, setError] = useState('');
  async function start() {
    if (!getAccessToken() && !(await probeSession())) { router.push(`/login?redirect=${encodeURIComponent(`/courses/${articleId}`)}`); return; }
    setBusy(true); setError('');
    try { await studyProgressClient.start(articleId); setStarted(true); }
    catch (caught) {
      if ((caught as { status?: number }).status === 401) router.push(`/login?redirect=${encodeURIComponent(`/courses/${articleId}`)}`);
      else setError('Chưa lưu được trạng thái bắt đầu. Hãy thử lại.');
    } finally { setBusy(false); }
  }
  return <div style={{ margin: '24px 0' }}>
    <button type="button" onClick={() => void start()} disabled={busy || started} style={{ padding: '12px 20px', borderRadius: 12, background: '#155e4b', color: 'white', border: 0, cursor: 'pointer' }}>{busy ? 'Đang lưu…' : started ? 'Đã lưu vào khóa đang học' : 'Bắt đầu học khóa này'}</button>
    {' '}<Link href="/learning/progress">Tiến độ học tập</Link>
    {error && <p role="alert">{error}</p>}
  </div>;
}
