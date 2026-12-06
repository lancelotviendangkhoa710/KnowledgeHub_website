'use client';

import Link from 'next/link';
import { useState } from 'react';
import type { FormEvent } from 'react';
import admin from '@/components/content/admin/admin.module.css';
import Select from '@/components/ui/Select';
import { errorMessage } from '@/lib/accountClient';
import { agentWorkflowClient } from '@/lib/agentWorkflowClient';
import type { GeneratedCourse, PlaylistPreview } from '@/lib/agentWorkflowClient';
import { canCreateCourses } from '@/lib/auth';
import { translateServerMessage } from '@/lib/serverMessages';
import { useAgentAccess } from '@/lib/useAgentAccess';
import CreatedCourse from './CreatedCourse';
import styles from './agentCreate.module.css';

const VIDEO_COUNTS = Array.from({ length: 19 }, (_, index) => ({ value: String(index + 2), label: `${index + 2} video` }));

export default function AgentCoursePage() {
  const { user, checking } = useAgentAccess();
  const [topic, setTopic] = useState('');
  const [maxVideos, setMaxVideos] = useState('4');
  const [course, setCourse] = useState<GeneratedCourse | null>(null);
  const [playlists, setPlaylists] = useState<PlaylistPreview[]>([]);
  const [playlist, setPlaylist] = useState<PlaylistPreview | null>(null);
  const [selected, setSelected] = useState<string[]>([]);
  const [searched, setSearched] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const allowed = canCreateCourses(user);

  function choose(value: PlaylistPreview) {
    setPlaylist(value);
    setSelected(value.videos.filter(v => v.available).slice(0, Number(maxVideos)).map(v => v.video_id));
  }

  async function search(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || !allowed) return;
    setBusy(true); setError(null); setPlaylist(null); setPlaylists([]); setSearched(false);
    try {
      const response = await agentWorkflowClient.findPlaylists(topic.trim());
      setPlaylists(response.data.playlists); setSearched(true);
    } catch (caught) { setError(errorMessage(caught, 'Không tải được playlist. Vui lòng thử lại.')); }
    finally { setBusy(false); }
  }

  async function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!allowed || busy || !playlist || selected.length < 2 || selected.length > Number(maxVideos)) return;
    setBusy(true);
    setError(null);
    try {
      const response = await agentWorkflowClient.createCourse(topic.trim(), Number(maxVideos), playlist.source_playlist_id, playlist.videos.filter(v => selected.includes(v.video_id)).map(v => v.video_id));
      setCourse(response.data);
    } catch (caught) {
      setError(translateServerMessage(errorMessage(caught, 'Không tạo được khóa học. Vui lòng thử lại.')));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className={admin.wrap}>
      <nav className={styles.crumb} aria-label="Đường dẫn">
        <Link href="/courses/manage">Studio</Link><span aria-hidden="true">/</span><span>Tạo từ YouTube</span>
      </nav>
      <header className={styles.head}>
        <h1>Tạo khóa học từ YouTube</h1>
        <p>Tìm playlist YouTube theo chủ đề, chọn video muốn giữ rồi để AI soạn nội dung và đăng khóa học.</p>
      </header>

      <div className={styles.column}>
        {checking ? (
          <p role="status" aria-busy="true" className={admin.loading}>Đang kiểm tra quyền truy cập...</p>
        ) : !user ? (
          <div className={admin.state}>
            <h3>Cần đăng nhập</h3>
            <p>Hãy đăng nhập để tạo khóa học.</p>
            <Link className={admin.btn} href="/login?redirect=/courses/agent-create">Đăng nhập</Link>
          </div>
        ) : !allowed ? (
          <div className={admin.state} role="alert">
            <h3>Không có quyền</h3>
            <p>Chức năng này dành cho Người viết và Quản trị viên.</p>
          </div>
        ) : course ? (
          <CreatedCourse course={course} onAgain={() => { setCourse(null); setTopic(''); setPlaylist(null); setPlaylists([]); setSearched(false); }} />
        ) : (
          <>
            <form className={admin.panel} onSubmit={(event) => void search(event)}>
              <div className={admin.panelH}>Thông tin khóa học</div>
              <div className={admin.panelB}>
                <div className={admin.fgrid}>
                  <div className={`${admin.field} ${admin.full}`}>
                    <label htmlFor="yt-topic">Chủ đề khóa học</label>
                    <input id="yt-topic" required minLength={3} maxLength={200} value={topic} disabled={busy} autoComplete="off" placeholder="Ví dụ: Python cho người mới bắt đầu" onChange={(event) => { setTopic(event.target.value); setPlaylist(null); setPlaylists([]); setSearched(false); }} />
                  </div>
                  <div className={admin.field}>
                    <span className={admin.lbl}>Số video tối đa</span>
                    <Select ariaLabel="Số video tối đa" value={maxVideos} onChange={setMaxVideos} options={VIDEO_COUNTS} disabled={busy} />
                  </div>
                </div>
                <p className={styles.hint}>Khóa học được xuất bản ngay sau khi hệ thống kiểm tra video và nội dung. Bạn quản lý hoặc lưu trữ được trong Studio.</p>
                <div className={admin.btns}>
                  <button className={admin.btn} type="submit" disabled={busy || topic.trim().length < 3}>{busy ? 'Đang xử lý...' : 'Tìm playlist'}</button>
                  <Link className={`${admin.btn} ${admin.ghost}`} href="/courses/manage">Về Studio</Link>
                </div>
              </div>
            </form>
            {searched && playlists.length === 0 && <p role="status">Không tìm thấy playlist công khai. Hãy thử chủ đề khác.</p>}
            {playlists.length > 0 && <section className={admin.panel} aria-label="Chọn playlist">
              <div className={admin.panelB}><h2>Chọn playlist</h2>
                {playlists.map(p => <p key={p.source_playlist_id}><button type="button" className={`${admin.btn} ${admin.ghost} ${styles.playlist}`} disabled={busy} aria-pressed={playlist?.source_playlist_id === p.source_playlist_id} onClick={() => choose(p)}>{p.source_playlist_title} — {p.total_videos} video</button></p>)}
              </div>
            </section>}
            {playlist && <form className={admin.panel} onSubmit={event => void create(event)}>
              <div className={admin.panelB}><h2>{playlist.source_playlist_title}</h2>
                {playlist.total_videos > Number(maxVideos) && <p role="status">Playlist có {playlist.total_videos} video, vượt giới hạn {maxVideos}. Bạn có thể tăng giới hạn ở trên (tối đa 20) hoặc chọn video muốn giữ.</p>}
                {playlist.truncated && <p>Đang hiển thị 500 video đầu của playlist.</p>}
                <p aria-live="polite">Giữ {selected.length} · Bỏ {playlist.total_videos - selected.length}. Chọn từ 2 đến {maxVideos} video.</p>
                <div className={admin.btns}><button type="button" className={admin.btn} disabled={busy} onClick={() => setSelected(playlist.videos.filter(v => v.available).slice(0, Number(maxVideos)).map(v => v.video_id))}>Lấy {maxVideos} video đầu khả dụng</button><button type="button" className={`${admin.btn} ${admin.ghost}`} disabled={busy} onClick={() => setSelected([])}>Bỏ chọn tất cả</button></div>
                <ol className={styles.videoList}>{playlist.videos.map(v => <li key={v.video_id}><label><input type="checkbox" checked={selected.includes(v.video_id)} disabled={busy || !v.available || (!selected.includes(v.video_id) && selected.length >= Number(maxVideos))} onChange={event => setSelected(event.target.checked ? [...selected, v.video_id] : selected.filter(id => id !== v.video_id))} /> {v.title}{!v.available && ' — Không khả dụng để nhúng'}</label> <a href={`https://www.youtube.com/watch?v=${encodeURIComponent(v.video_id)}`} target="_blank" rel="noopener noreferrer">Xem video</a></li>)}</ol>
                <p>AI sẽ soạn nội dung từ các video bạn giữ, theo thứ tự playlist. Khóa học sẽ được xuất bản sau khi kiểm tra.</p>
                <button className={admin.btn} type="submit" disabled={busy || selected.length < 2 || selected.length > Number(maxVideos)}>{busy ? 'Đang xử lý...' : 'Tạo và đăng khóa học'}</button>
              </div>
            </form>}
            {busy && <p className={admin.info} role="status">Đang tìm playlist và soạn nội dung. Việc này có thể mất một đến hai phút, bạn giữ trang này mở.</p>}
            {error && <p className={admin.notice} role="alert">{error}</p>}
          </>
        )}
      </div>
    </div>
  );
}
