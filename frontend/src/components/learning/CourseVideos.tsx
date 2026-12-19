'use client';

import { useEffect, useState } from 'react';
import { api } from '@/lib/api';
import YouTubeEmbed from '@/components/content/YouTubeEmbed';
import styles from './courseQuiz.module.css';

type Video = { position: number; video_id: string; title: string };
type Envelope = { status: 'success'; data: { total: number; videos: Video[] } };

export default function CourseVideos({ articleId }: { articleId: string }) {
  const [videos, setVideos] = useState<Video[]>([]);
  const [total, setTotal] = useState(0);
  const [page, setPage] = useState(1);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let active = true;
    api.get<Envelope>(`/v1/articles/${articleId}/videos?page=1`)
      .then(response => { if (active) { setVideos(response.data.videos); setTotal(response.data.total); setPage(1); } })
      .catch(() => { if (active) setError('Không tải được danh sách video.'); });
    return () => { active = false; };
  }, [articleId]);

  async function more() {
    setBusy(true); setError(null);
    try {
      const next = page + 1;
      const response = await api.get<Envelope>(`/v1/articles/${articleId}/videos?page=${next}`);
      setVideos(previous => [...previous, ...response.data.videos]); setPage(next);
    } catch { setError('Không tải được video tiếp theo.'); }
    finally { setBusy(false); }
  }

  if (total === 0 && !error) return null;
  return <section className={styles.videos} aria-label="Các video của khóa học">
    <h2>Video khóa học ({total})</h2>
    {videos.map(video => <div key={`${video.position}-${video.video_id}`}>
      <h3>{video.position}. {video.title}</h3>
      <YouTubeEmbed videoId={video.video_id} title={video.title} />
    </div>)}
    {videos.length < total && <button className={styles.button} type="button" onClick={() => void more()} disabled={busy}>
      {busy ? 'Đang tải…' : 'Xem thêm video'}
    </button>}
    {error && <p role="alert" className={styles.error}>{error}</p>}
  </section>;
}
