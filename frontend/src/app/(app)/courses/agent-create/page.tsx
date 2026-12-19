'use client';

import Link from 'next/link';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import admin from '@/components/content/admin/admin.module.css';
import Select from '@/components/ui/Select';
import { errorMessage } from '@/lib/accountClient';
import { agentWorkflowClient } from '@/lib/agentWorkflowClient';
import type { AgentCourseDraft, CourseCriteria, DraftListItem, DraftVideo, GeneratedCourse, PlaylistPreview, PlaylistVideo } from '@/lib/agentWorkflowClient';
import { canCreateCourses } from '@/lib/auth';
import { useAgentAccess } from '@/lib/useAgentAccess';
import styles from './agentCreate.module.css';

const levels = [
  { value: 'beginner', label: 'Mới bắt đầu' },
  { value: 'intermediate', label: 'Trung cấp' },
  { value: 'advanced', label: 'Nâng cao' },
];

export default function AgentCoursePage() {
  const { user, checking } = useAgentAccess();
  const allowed = canCreateCourses(user);
  const [criteria, setCriteria] = useState<CourseCriteria>({ topic: '', goal: '', level: 'beginner', language: 'vi' });
  const [notes, setNotes] = useState('');
  const [playlists, setPlaylists] = useState<PlaylistPreview[]>([]);
  const [playlist, setPlaylist] = useState<PlaylistPreview | null>(null);
  const [videos, setVideos] = useState<PlaylistVideo[]>([]);
  const [nextPage, setNextPage] = useState<string | null>(null);
  const [excluded, setExcluded] = useState<string[]>([]);
  const [saved, setSaved] = useState<DraftListItem[]>([]);
  const [draft, setDraft] = useState<AgentCourseDraft | null>(null);
  const [draftVideos, setDraftVideos] = useState<DraftVideo[]>([]);
  const [draftVideoPage, setDraftVideoPage] = useState(1);
  const [draftExcluded, setDraftExcluded] = useState<string[]>([]);
  const [reviewLoading, setReviewLoading] = useState(false);
  const [published, setPublished] = useState<GeneratedCourse | null>(null);
  const [busy, setBusy] = useState(false);
  const [searched, setSearched] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const activeDraftId = draft?.id;
  const activeDraftStatus = draft?.status;
  const activeDraftExclusions = draft?.excluded_video_ids;
  const selectionChanged = !!draft && (draftExcluded.length !== draft.excluded_video_ids.length ||
    draftExcluded.some(id => !draft.excluded_video_ids.includes(id)));

  useEffect(() => {
    if (allowed) void agentWorkflowClient.drafts().then(response => setSaved(response.data)).catch(() => undefined);
  }, [allowed]);

  useEffect(() => {
    if (!activeDraftId || !activeDraftStatus || !['queued', 'processing'].includes(activeDraftStatus)) return;
    const timer = window.setInterval(() => {
      void agentWorkflowClient.draft(activeDraftId).then(response => setDraft(response.data)).catch(() => setError('Không cập nhật được tiến độ bản nháp.'));
    }, 2500);
    return () => window.clearInterval(timer);
  }, [activeDraftId, activeDraftStatus]);

  useEffect(() => {
    if (!activeDraftId || !activeDraftStatus || !['ready', 'needs_input'].includes(activeDraftStatus)) return;
    let cancelled = false;
    void agentWorkflowClient.draftVideos(activeDraftId, 1).then(response => {
      if (cancelled) return;
      setDraftVideos(response.data);
      setDraftVideoPage(1);
      setDraftExcluded(activeDraftExclusions ?? []);
    }).catch(() => { if (!cancelled) setError('Không tải được danh sách video của bản nháp.'); });
    return () => { cancelled = true; };
  }, [activeDraftId, activeDraftStatus, activeDraftExclusions]);

  async function loadDraftVideoPage(page: number) {
    if (!draft || reviewLoading || page < 1 || page > Math.ceil(draft.scanned_count / 50)) return;
    setReviewLoading(true); setError(null);
    try {
      setDraftVideos((await agentWorkflowClient.draftVideos(draft.id, page)).data);
      setDraftVideoPage(page);
    } catch (caught) { setError(errorMessage(caught, 'Không tải được danh sách video.')); }
    finally { setReviewLoading(false); }
  }

  async function search(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (busy || !allowed) return;
    setBusy(true); setError(null); setPlaylist(null); setPlaylists([]); setSearched(false);
    try {
      const response = await agentWorkflowClient.discover(criteria);
      setPlaylists(response.data.playlists); setSearched(true);
    } catch (caught) { setError(errorMessage(caught, 'Không tìm được playlist.')); }
    finally { setBusy(false); }
  }

  function choose(value: PlaylistPreview) {
    setPlaylist(value); setVideos(value.videos); setNextPage(value.next_page_token);
    setExcluded(value.videos.filter(video => !video.available).map(video => video.video_id));
  }

  async function loadMore() {
    if (!playlist || !nextPage || busy) return;
    setBusy(true); setError(null);
    try {
      const response = await agentWorkflowClient.playlistPage(playlist.source_playlist_id, nextPage);
      setVideos(previous => [...previous, ...response.data.videos]);
      setExcluded(previous => [...previous, ...response.data.videos.filter(video => !video.available).map(video => video.video_id)]);
      setNextPage(response.data.next_page_token);
    } catch (caught) { setError(errorMessage(caught, 'Không tải được video tiếp theo.')); }
    finally { setBusy(false); }
  }

  async function startDraft() {
    if (!playlist || busy) return;
    setBusy(true); setError(null);
    try {
      const response = await agentWorkflowClient.startDraft(criteria, playlist, notes, Array.from(new Set(excluded)));
      setDraft(response.data); setPlaylist(null); setPlaylists([]);
      setSaved(previous => [{ id: response.data.id, topic: response.data.topic,
        playlist_title: response.data.playlist_title, status: response.data.status,
        phase: response.data.phase, scanned_count: 0, title: null, article_id: null }, ...previous]);
      setNotice('Đã lưu bản nháp. Bạn có thể rời trang và quay lại sau.');
    } catch (caught) { setError(errorMessage(caught, 'Không tạo được bản nháp.')); }
    finally { setBusy(false); }
  }

  async function resume(id: string) {
    setBusy(true); setError(null);
    try { setDraft((await agentWorkflowClient.draft(id)).data); setPublished(null); }
    catch (caught) { setError(errorMessage(caught, 'Không tải được bản nháp.')); }
    finally { setBusy(false); }
  }

  async function changeDraft(action: 'save' | 'publish' | 'notes' | 'videos' | 'remove-issues' | 'retry' | 'rescan') {
    if (!draft || busy) return;
    setBusy(true); setError(null); setNotice(null);
    try {
      if (action === 'retry') setDraft((await agentWorkflowClient.retryDraft(draft.id)).data);
      else if (action === 'rescan') setDraft((await agentWorkflowClient.rescanDraft(draft.id)).data);
      else if (action === 'notes') setDraft((await agentWorkflowClient.updateDraft(draft.id, { notes: draft.notes })).data);
      else if (action === 'videos') setDraft((await agentWorkflowClient.updateDraft(draft.id, { excluded_video_ids: draftExcluded })).data);
      else if (action === 'remove-issues') {
        setDraft((await agentWorkflowClient.updateDraft(draft.id, {
          excluded_video_ids: [...new Set([...draftExcluded, ...draft.issues.map(issue => issue.video_id)])],
        })).data);
      } else {
        const updated = (await agentWorkflowClient.updateDraft(draft.id, {
          title: draft.title, summary: draft.summary, questions: draft.questions,
        })).data;
        setDraft(updated);
        if (action === 'publish') setPublished((await agentWorkflowClient.publishDraft(draft.id)).data);
        else setNotice('Đã lưu bản nháp.');
      }
    } catch (caught) { setError(errorMessage(caught, 'Không xử lý được bản nháp.')); }
    finally { setBusy(false); }
  }

  function editQuestion(index: number, field: 'prompt' | 'explanation' | 'correct_index' | 'options', value: string | number | string[]) {
    setDraft(previous => previous ? { ...previous, questions: previous.questions.map((question, position) =>
      position === index ? { ...question, [field]: value } : question) } : previous);
  }

  return <div className={admin.wrap}>
    <nav className={styles.crumb} aria-label="Đường dẫn"><Link href="/courses/manage">Studio</Link><span aria-hidden="true">/</span><span>Tạo từ YouTube</span></nav>
    <header className={styles.head}><h1>Tạo khóa học từ YouTube</h1>
      <p>Tìm playlist phù hợp, giữ các video cần học, duyệt nội dung và bài trắc nghiệm trước khi đăng.</p></header>
    <div className={styles.column}>
      {checking ? <p role="status">Đang kiểm tra quyền truy cập...</p>
        : !user ? <p>Cần <Link href="/login?redirect=/courses/agent-create">đăng nhập</Link> để tạo khóa học.</p>
          : !allowed ? <p role="alert">Chức năng này dành cho Người viết và Quản trị viên.</p>
            : published ? <section className={admin.panel}><div className={admin.panelB}>
              <h2>Đã đăng khóa học</h2><Link className={admin.btn} href={`/courses/${published.slug}`}>Mở khóa học</Link>
            </div></section>
              : draft ? <section className={admin.panel}><div className={admin.panelB}>
                <button className={`${admin.btn} ${admin.ghost}`} type="button" onClick={() => { setDraft(null); setNotice(null); }}>← Tạo khóa học khác</button>
                <h2>{draft.title || draft.playlist_title}</h2>
                <p role="status">Trạng thái: {draft.status} · Bước: {draft.phase} · Đã quét {draft.scanned_count} video · Chọn {draft.selected_count} video · Tổng thời lượng {Math.round(draft.total_duration_seconds / 60)} phút.</p>
                {draft.status === 'processing' || draft.status === 'queued' ? <p>Hệ thống đang xử lý theo đợt. Bạn có thể rời trang và quay lại.</p> : null}
                {['queued', 'processing'].includes(draft.status) && Date.now() - new Date(draft.updated_at).getTime() > 5 * 60 * 1000 &&
                  <button className={admin.btn} type="button" disabled={busy} onClick={() => void changeDraft('retry')}>Khôi phục tác vụ</button>}
                {draft.status === 'failed' && <button className={admin.btn} type="button" disabled={busy} onClick={() => void changeDraft('retry')}>Thử lại bước lỗi</button>}
                {draft.status === 'published' && draft.article_id && <Link className={admin.btn} href={`/courses/${draft.article_id}`}>Mở khóa học</Link>}
                {draft.status === 'needs_input' && <><p>Thông tin YouTube chưa đủ để viết câu hỏi có căn cứ. Hãy thêm ghi chú hoặc phụ đề rồi tạo lại.</p>
                  <label className={admin.field}>Ghi chú hoặc phụ đề<textarea value={draft.notes} maxLength={3000}
                    onChange={event => setDraft({ ...draft, notes: event.target.value })} /></label>
                  <button className={admin.btn} type="button" disabled={busy || draft.notes.trim().length < 20}
                    onClick={() => void changeDraft('notes')}>Tạo lại từ ghi chú</button></>}
                {['ready', 'needs_input'].includes(draft.status) && <section>
                  <h3>Duyệt video trong playlist</h3>
                  <p>Trang {draftVideoPage}/{Math.max(1, Math.ceil(draft.scanned_count / 50))}. Bỏ chọn video không phù hợp rồi lưu lựa chọn trước khi đăng.</p>
                  <ol className={styles.videoList} start={(draftVideoPage - 1) * 50 + 1}>
                    {draftVideos.map(video => <li key={`${video.position}-${video.video_id}`}><label>
                      <input type="checkbox" checked={!draftExcluded.includes(video.video_id)}
                        onChange={event => setDraftExcluded(previous => event.target.checked
                          ? previous.filter(id => id !== video.video_id) : [...previous, video.video_id])} />
                      {' '}{video.title}{!video.available && ' — Không khả dụng'}
                    </label><a href={`https://www.youtube.com/watch?v=${encodeURIComponent(video.video_id)}`}
                      target="_blank" rel="noopener noreferrer">Xem video</a></li>)}
                  </ol>
                  <div className={admin.btns}>
                    <button className={`${admin.btn} ${admin.ghost}`} type="button" disabled={reviewLoading || draftVideoPage <= 1}
                      onClick={() => void loadDraftVideoPage(draftVideoPage - 1)}>Trang trước</button>
                    <button className={`${admin.btn} ${admin.ghost}`} type="button" disabled={reviewLoading || draftVideoPage * 50 >= draft.scanned_count}
                      onClick={() => void loadDraftVideoPage(draftVideoPage + 1)}>Trang sau</button>
                    <button className={admin.btn} type="button" disabled={busy || !selectionChanged}
                      onClick={() => void changeDraft('videos')}>Lưu lựa chọn video</button>
                  </div>
                </section>}
                {draft.issue_count > 0 && !['queued', 'processing'].includes(draft.status) && <div role="alert"><h3>Video không còn khả dụng ({draft.issue_count})</h3>
                  <ul>{draft.issues.map(issue => <li key={`${issue.position}-${issue.video_id}`}>{issue.position}. {issue.title}</li>)}</ul>
                  <div className={admin.btns}>
                    <button className={admin.btn} type="button" disabled={busy} onClick={() => void changeDraft('rescan')}>Kiểm tra lại playlist</button>
                    <button className={`${admin.btn} ${admin.ghost}`} type="button" disabled={busy} onClick={() => void changeDraft('remove-issues')}>Bỏ các video lỗi</button>
                  </div>
                </div>}
                {draft.status === 'ready' && <>
                  <p>Phần giới thiệu và câu hỏi dựa trên thông tin YouTube cùng ghi chú của bạn; hệ thống không tự đọc nội dung video.</p>
                  <label className={admin.field}>Tên khóa học<input value={draft.title ?? ''} maxLength={200}
                    onChange={event => setDraft({ ...draft, title: event.target.value })} /></label>
                  <label className={admin.field}>Giới thiệu khóa học<textarea value={draft.summary ?? ''} maxLength={2000}
                    onChange={event => setDraft({ ...draft, summary: event.target.value })} /></label>
                  <h3>Bài trắc nghiệm cuối khóa</h3>
                  {draft.questions.map((question, index) => <fieldset key={index} style={{ marginBottom: '1rem' }}>
                    <legend>Câu {index + 1}</legend>
                    <label className={admin.field}>Câu hỏi<input value={question.prompt} maxLength={1000}
                      onChange={event => editQuestion(index, 'prompt', event.target.value)} /></label>
                    {question.options.map((option, optionIndex) => <label className={admin.field} key={optionIndex}>
                      Đáp án {optionIndex + 1} {question.correct_index === optionIndex ? '(đúng)' : ''}
                      <input type="radio" name={`agent-correct-${index}`} checked={question.correct_index === optionIndex}
                        onChange={() => editQuestion(index, 'correct_index', optionIndex)} />
                      <input value={option} maxLength={500} onChange={event => editQuestion(index, 'options',
                        question.options.map((item, position) => position === optionIndex ? event.target.value : item))} />
                    </label>)}
                    <label className={admin.field}>Giải thích<textarea value={question.explanation} maxLength={1000}
                      onChange={event => editQuestion(index, 'explanation', event.target.value)} /></label>
                    {draft.questions.length > 5 && <button type="button" onClick={() => setDraft(previous => previous ? {
                      ...previous, questions: previous.questions.filter((_, position) => position !== index),
                    } : previous)}>Xóa câu</button>}
                  </fieldset>)}
                  {draft.questions.length < 10 && <button type="button" onClick={() => setDraft(previous => previous ? {
                    ...previous, questions: [...previous.questions, { prompt: '', options: ['', '', '', ''], correct_index: 0, explanation: '' }],
                  } : previous)}>Thêm câu</button>}
                  <div className={admin.btns}>
                    <button className={`${admin.btn} ${admin.ghost}`} type="button" disabled={busy} onClick={() => void changeDraft('save')}>Lưu bản nháp</button>
                    <button className={admin.btn} type="button" disabled={busy || draft.issue_count > 0 || selectionChanged || draftVideos.length === 0} onClick={() => void changeDraft('publish')}>Lưu và đăng khóa học</button>
                  </div>
                </>}
              </div></section>
                : <>
                  <form className={admin.panel} onSubmit={event => void search(event)}><div className={admin.panelH}>Thông tin khóa học</div><div className={admin.panelB}>
                    <div className={admin.fgrid}>
                      <label className={`${admin.field} ${admin.full}`}>Chủ đề khóa học
                        <input required minLength={3} maxLength={200} value={criteria.topic} placeholder="Ví dụ: Python cho người mới bắt đầu"
                          onChange={event => setCriteria({ ...criteria, topic: event.target.value })} /></label>
                      <label className={`${admin.field} ${admin.full}`}>Mục tiêu học tập
                        <input required minLength={3} maxLength={500} value={criteria.goal} placeholder="Ví dụ: tự xây một ứng dụng nhỏ"
                          onChange={event => setCriteria({ ...criteria, goal: event.target.value })} /></label>
                      <div className={admin.field}><span className={admin.lbl}>Trình độ</span>
                        <Select ariaLabel="Trình độ" value={criteria.level} options={levels}
                          onChange={value => setCriteria({ ...criteria, level: value as CourseCriteria['level'] })} /></div>
                      <label className={admin.field}>Ngôn ngữ
                        <input value={criteria.language} minLength={2} maxLength={30} onChange={event => setCriteria({ ...criteria, language: event.target.value })} /></label>
                      <label className={`${admin.field} ${admin.full}`}>Ghi chú hoặc phụ đề (không bắt buộc)
                        <textarea value={notes} maxLength={3000} onChange={event => setNotes(event.target.value)} /></label>
                    </div>
                    <p>AI chỉ dựa trên thông tin YouTube và ghi chú bạn cung cấp. Bạn sẽ duyệt khóa học trước khi đăng.</p>
                    <div className={admin.btns}><button className={admin.btn} type="submit" disabled={busy || criteria.topic.trim().length < 3 || criteria.goal.trim().length < 3}>Tìm playlist</button>
                      <Link className={`${admin.btn} ${admin.ghost}`} href="/courses/manage">Về Studio</Link></div>
                  </div></form>
                  {saved.length > 0 && <section className={admin.panel}><div className={admin.panelB}><h2>Bản nháp đã lưu</h2>
                    {saved.map(item => <p key={item.id}><button type="button" className={`${admin.btn} ${admin.ghost}`} onClick={() => void resume(item.id)}>
                      {item.title || item.playlist_title} — {item.status}</button></p>)}
                  </div></section>}
                  {searched && playlists.length === 0 && <p role="status">Không tìm thấy playlist phù hợp. Hãy thử mục tiêu hoặc ngôn ngữ khác.</p>}
                  {playlists.length > 0 && <section className={admin.panel}><div className={admin.panelB}><h2>Chọn playlist</h2>
                    {playlists.map(item => <p key={item.source_playlist_id}><button type="button" className={`${admin.btn} ${admin.ghost} ${styles.playlist}`}
                      onClick={() => choose(item)} aria-pressed={playlist?.source_playlist_id === item.source_playlist_id}>
                      {item.source_playlist_title} — {item.total_videos} video · Điểm phù hợp {item.score}/100</button>
                      <span> Khớp mục tiêu {item.signals.topic_goal_match}% · Xem được {item.signals.available_sample}/{item.signals.sample_size} video mẫu
                        · Khớp ngôn ngữ {item.signals.language_match_sample}/{item.signals.available_sample}
                        · Liền mạch {item.signals.coherence_sample}% · {item.signals.level_hint ? 'Có dấu hiệu đúng trình độ' : 'Chưa rõ trình độ'}
                        · {item.signals.recent_sample ? 'Có video gần đây' : 'Chưa thấy video gần đây'}
                        · Tổng thời lượng ước tính {Math.round(item.signals.estimated_total_duration_seconds / 60)} phút</span>
                      {item.reasons.length > 0 && <small> Lý do: {item.reasons.join('; ')}.</small>}
                      {item.cautions.length > 0 && <small> Cần xem lại: {item.cautions.join('; ')}.</small>}</p>)}
                  </div></section>}
                  {playlist && <section className={admin.panel}><div className={admin.panelB}><h2>{playlist.source_playlist_title}</h2>
                    <p>Toàn bộ video xem được sẽ được chọn sẵn, kể cả các trang chưa tải. Bạn có thể bỏ chọn video không phù hợp.</p>
                    <p>Đang xem {videos.length}/{playlist.total_videos} video. Đã bỏ chọn {excluded.length} video.</p>
                    <div className={admin.btns}><button type="button" className={`${admin.btn} ${admin.ghost}`}
                      onClick={() => setExcluded(videos.filter(video => !video.available).map(video => video.video_id))}>Chọn lại video xem được</button>
                      <button type="button" className={`${admin.btn} ${admin.ghost}`}
                        onClick={() => setExcluded(videos.map(video => video.video_id))}>Bỏ chọn video đã tải</button></div>
                    <ol className={styles.videoList}>{videos.map((video, index) => <li key={`${index}-${video.video_id}`}><label>
                      <input type="checkbox" disabled={!video.available} checked={video.available && !excluded.includes(video.video_id)}
                        onChange={event => setExcluded(previous => event.target.checked ? previous.filter(id => id !== video.video_id) : [...previous, video.video_id])} />
                      {' '}{video.title}{!video.available && ' — Không khả dụng'}</label>
                      <a href={`https://www.youtube.com/watch?v=${encodeURIComponent(video.video_id)}`} target="_blank" rel="noopener noreferrer">Xem video</a></li>)}</ol>
                    {nextPage && <button className={`${admin.btn} ${admin.ghost}`} type="button" disabled={busy} onClick={() => void loadMore()}>Tải thêm video</button>}
                    <p>Hệ thống sẽ tiếp tục quét toàn bộ playlist ở chế độ nền. Video không khả dụng sẽ được báo trong bản nháp.</p>
                    <button className={admin.btn} type="button" disabled={busy} onClick={() => void startDraft()}>Tạo bản nháp</button>
                  </div></section>}
                </>}
      {notice && <p role="status" className={admin.info}>{notice}</p>}
      {error && <p role="alert" className={admin.notice}>{error}</p>}
    </div>
  </div>;
}
