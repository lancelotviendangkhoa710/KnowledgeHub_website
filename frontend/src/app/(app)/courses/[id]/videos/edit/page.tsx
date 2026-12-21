'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import { api } from '@/lib/api';
import styles from '../../../manage/studio.module.css';

type Video = { video_id: string; title: string };
type Envelope = { data: { total: number; videos: Video[] } };
function errorMessage(error: unknown, fallback: string): string {
  return error && typeof error === 'object' && 'message' in error && typeof error.message === 'string' ? error.message : fallback;
}

export default function CourseVideoEditor({ params }: { params: { id: string } }) {
  const [videos, setVideos] = useState<Video[]>([]);
  const [loading, setLoading] = useState(true);
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [retry, setRetry] = useState(0);
  const path = `/v1/articles/${encodeURIComponent(params.id)}/videos`;

  useEffect(() => {
    let active = true;
    setLoading(true); setLoaded(false); setError(null);
    async function load() {
      try {
        const all: Video[] = [];
        let page = 1;
        while (true) {
          const response = await api.get<Envelope>(`${path}/draft?page=${page}`);
          if (!active) return;
          all.push(...response.data.videos);
          if (all.length >= response.data.total) break;
          if (!response.data.videos.length) throw new Error('Danh sách video chưa tải đầy đủ.');
          page++;
        }
        setVideos(all.map(({ video_id, title }) => ({ video_id, title })));
        setLoaded(true);
      } catch (err) {
        if (active) setError(errorMessage(err, 'Không tải được video hoặc bạn không có quyền sửa.'));
      } finally { if (active) setLoading(false); }
    }
    void load();
    return () => { active = false; };
  }, [path, retry]);

  function move(index: number, offset: number) {
    setVideos(previous => {
      const next = [...previous];
      [next[index], next[index + offset]] = [next[index + offset], next[index]];
      return next;
    });
  }

  async function save() {
    setBusy(true); setError(null); setNotice(null);
    try {
      await api.put(path, { videos: videos.map(video => ({ video_id: video.video_id.trim(), title: video.title.trim() })) });
      setNotice('Đã lưu danh sách video.');
    } catch (err) { setError(errorMessage(err, 'Không lưu được video.')); }
    finally { setBusy(false); }
  }

  return <div className={styles.wrap}>
    <header className={styles.head}><h1>Sửa video khóa học</h1><p>Thay đổi video, tiêu đề và thứ tự phát. Danh sách được cập nhật ngay khi lưu.</p></header>
    <p><Link href="/courses/manage">Quay lại Studio</Link></p>
    {loading && <p role="status">Đang tải video...</p>}
    {error && <p role="alert" className={styles.notice}>{error}</p>}
    {!loading && !loaded && <button className={styles.btn} onClick={() => setRetry(value => value + 1)}>Thử lại</button>}
    {notice && <p role="status" className={styles.notice}>{notice}</p>}
    {loaded && <form onSubmit={event => { event.preventDefault(); void save(); }}>
      <fieldset disabled={busy} style={{ border: 0, padding: 0 }}>
        <legend>Danh sách video ({videos.length})</legend>
        {videos.map((video, index) => <div className={styles.tools} key={index}>
          <label>Video {index + 1} — ID YouTube <input required pattern="[A-Za-z0-9_-]{11}" maxLength={11} value={video.video_id} onChange={event => setVideos(previous => previous.map((item, i) => i === index ? { ...item, video_id: event.target.value } : item))} /></label>
          <label>Tiêu đề <input required maxLength={200} value={video.title} onChange={event => setVideos(previous => previous.map((item, i) => i === index ? { ...item, title: event.target.value } : item))} /></label>
          <button type="button" className={styles.btn} disabled={index === 0} onClick={() => move(index, -1)} aria-label={`Chuyển video ${index + 1} lên`}>Lên</button>
          <button type="button" className={styles.btn} disabled={index === videos.length - 1} onClick={() => move(index, 1)} aria-label={`Chuyển video ${index + 1} xuống`}>Xuống</button>
          <button type="button" className={styles.btn} onClick={() => setVideos(previous => previous.filter((_, i) => i !== index))} aria-label={`Gỡ video ${index + 1}`}>Gỡ</button>
        </div>)}
        <div className={styles.tools}>
          <button type="button" className={styles.btn} onClick={() => setVideos(previous => [...previous, { video_id: '', title: '' }])}>Thêm video</button>
          <button type="submit" className={styles.btn}>{busy ? 'Đang lưu...' : 'Lưu video'}</button>
        </div>
      </fieldset>
    </form>}
  </div>;
}
