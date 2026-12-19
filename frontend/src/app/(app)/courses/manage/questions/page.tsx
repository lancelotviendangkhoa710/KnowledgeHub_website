'use client';

import Link from 'next/link';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import ConfirmDialog from '@/components/content/admin/ConfirmDialog';
import {
  AssessmentLevel, AssessmentQuestion, AssessmentStatus, AssessmentTrack, firstError,
  LEVEL_LABELS, placementClient, questionBankClient, STATUS_LABELS, TRACK_LABELS,
} from '@/lib/assessmentClient';
import studio from '../studio.module.css';
import s from './questions.module.css';
import { useStudioUser } from './useStudioUser';

const TRACKS = Object.keys(TRACK_LABELS) as AssessmentTrack[];
const LEVELS = Object.keys(LEVEL_LABELS) as AssessmentLevel[];
/** Bài kiểm tra cần ít nhất chừng này câu đã xuất bản ở mỗi trình độ để chấm được. */
const MIN_PER_LEVEL = 2;

const STATUS_CLASS: Record<AssessmentStatus, string> = { published: studio.ok, draft: studio.draft, archived: studio.bad };

function shortDate(value: string): string {
  return new Date(value).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Asia/Ho_Chi_Minh' });
}

/** ASM-01: Studio › Ngân hàng câu hỏi kiểm tra đầu vào. Contributor thấy câu của mình, admin thấy tất cả. */
export default function QuestionBankPage() {
  const { user, checked, canWrite } = useStudioUser();
  const [questions, setQuestions] = useState<AssessmentQuestion[]>([]);
  const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading');
  const [track, setTrack] = useState('');
  const [state, setState] = useState('');
  const [query, setQuery] = useState('');
  const [busyIds, setBusyIds] = useState<ReadonlySet<string>>(() => new Set());
  const markBusy = (id: string, on: boolean) => setBusyIds((current) => {
    const next = new Set(current);
    if (on) next.add(id); else next.delete(id);
    return next;
  });
  const [notice, setNotice] = useState<{ text: string; error?: boolean } | null>(null);
  const [deleting, setDeleting] = useState<AssessmentQuestion | null>(null);
  const [deleteError, setDeleteError] = useState<string | null>(null);

  // A contributor's list holds only their own questions; readiness depends on the whole bank.
  const [bankCounts, setBankCounts] = useState<Partial<Record<AssessmentTrack, Record<AssessmentLevel, number>>> | null>(null);
  const [countsFailed, setCountsFailed] = useState(false);
  // A slow earlier response must not overwrite counts fetched after a publish.
  const countsRequest = useRef(0);
  const loadCounts = useCallback(() => {
    const request = ++countsRequest.current;
    setCountsFailed(false);
    placementClient.tracks()
      .then((result) => {
        if (request !== countsRequest.current) return;
        setBankCounts(Object.fromEntries(result.data.map((item) => [item.key, item.counts])));
      })
      .catch(() => { if (request === countsRequest.current) setCountsFailed(true); });
  }, []);

  const load = useCallback(async () => {
    setStatus('loading');
    loadCounts();
    try {
      const result = await questionBankClient.list();
      setQuestions(result.data);
      setStatus('ready');
    } catch {
      setStatus('error');
    }
  }, [loadCounts]);

  useEffect(() => { if (checked && canWrite) void load(); }, [checked, canWrite, load]);

  const shown = useMemo(() => {
    const text = query.trim().toLowerCase();
    return questions.filter((question) => (!track || question.track === track)
      && (!state || question.status === state)
      && (!text || question.prompt.toLowerCase().includes(text) || question.skill.toLowerCase().includes(text)));
  }, [questions, track, state, query]);

  // ASM-04: có 28 hướng nghề; chỉ hiện thẻ cho hướng đã có câu xuất bản hoặc đang được lọc.
  // Contributor's own list is not the whole bank, so no cards until the bank counts arrive.
  const coverage = useMemo(() => (bankCounts ? TRACKS.map((key) => ({
    key,
    counts: LEVELS.map((level) => bankCounts[key]?.[level] ?? 0),
  })).filter((row) => row.key === track || row.counts.some((count) => count > 0)) : []), [bankCounts, track]);

  function replace(next: AssessmentQuestion) {
    setQuestions((list) => list.map((question) => (question.id === next.id ? next : question)));
  }

  async function change(question: AssessmentQuestion, action: 'publish' | 'archive') {
    markBusy(question.id, true);
    setNotice(null);
    try {
      const result = await questionBankClient[action](question.id);
      replace(result.data);
      loadCounts();
      setNotice({ text: action === 'publish' ? 'Đã xuất bản câu hỏi. Câu này sẽ xuất hiện trong bài kiểm tra.' : 'Đã lưu trữ câu hỏi.' });
    } catch (error) {
      setNotice({ text: firstError(error, 'Không cập nhật được câu hỏi. Vui lòng thử lại.'), error: true });
    } finally {
      markBusy(question.id, false);
    }
  }

  async function confirmDelete() {
    if (!deleting) return;
    const target = deleting;
    markBusy(target.id, true);
    setDeleteError(null);
    try {
      await questionBankClient.remove(target.id);
      setQuestions((list) => list.filter((question) => question.id !== target.id));
      setDeleting(null);
      loadCounts();
      setNotice({ text: 'Đã xóa câu hỏi.' });
    } catch (error) {
      setDeleteError(firstError(error, 'Không xóa được câu hỏi.'));
    } finally {
      markBusy(target.id, false);
    }
  }

  if (checked && !user) {
    return (
      <div className={studio.wrap}>
        <div className={studio.state}><h2>Cần đăng nhập</h2><p>Đăng nhập bằng tài khoản contributor để soạn câu hỏi.</p>
          <div className={studio.stateActions}><Link className={studio.btn} href="/login?redirect=%2Fcourses%2Fmanage%2Fquestions">Đăng nhập</Link></div></div>
      </div>
    );
  }
  if (checked && !canWrite) {
    return (
      <div className={studio.wrap}>
        <div className={studio.state}><h2>Chưa có quyền soạn câu hỏi</h2><p>Chỉ contributor và admin mới soạn được ngân hàng câu hỏi.</p></div>
      </div>
    );
  }

  return (
    <div className={studio.wrap}>
      <nav className={s.crumbs} aria-label="Đường dẫn"><Link href="/courses/manage">Studio</Link><span aria-hidden="true">/</span><span>Ngân hàng câu hỏi</span></nav>
      <header className={studio.head} style={{ paddingTop: 12 }}>
        <div className={studio.row}>
          <div>
            <h1>Ngân hàng câu hỏi</h1>
            <p>Câu hỏi trắc nghiệm cho bài kiểm tra đầu vào. Chỉ câu đã xuất bản mới được dùng để xếp trình độ người mới.</p>
          </div>
          <div className={studio.btns}>
            <Link className={studio.btn} href="/courses/manage/questions/new">
              <svg className={studio.icon} viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14" /></svg>
              Thêm câu hỏi
            </Link>
          </div>
        </div>
      </header>

      {status === 'ready' && (
        <section className={s.coverage} aria-label="Số câu đã xuất bản theo hướng nghề">
          {coverage.map((row) => (
            <div key={row.key} className={s.cov}>
              <h2>{TRACK_LABELS[row.key]}</h2>
              <p>Câu đã xuất bản trong cả ngân hàng theo trình độ (cần ≥ {MIN_PER_LEVEL} mỗi mức)</p>
              <div className={s.covRow}>
                {LEVELS.map((level, index) => (
                  <div key={level} className={`${s.covCell} ${row.counts[index] < MIN_PER_LEVEL ? s.covLow : ''}`}>
                    <b>{row.counts[index]}</b><span>{LEVEL_LABELS[level]}</span>
                  </div>
                ))}
              </div>
            </div>
          ))}
        </section>
      )}
      {status === 'ready' && countsFailed && (
        <div className={`${studio.notice} ${studio.err}`} role="alert">
          <span>Không tải được số câu đã xuất bản theo hướng nghề.</span>
          <button type="button" onClick={loadCounts}>Thử lại</button>
        </div>
      )}

      {notice && (
        <div className={`${studio.notice} ${notice.error ? studio.err : ''}`} role={notice.error ? 'alert' : 'status'}>
          <span>{notice.text}</span>
          <button type="button" onClick={() => setNotice(null)} aria-label="Đóng thông báo">×</button>
        </div>
      )}

      <div className={studio.tools}>
        <label className={studio.search}>
          <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
          <span className={studio.srOnly}>Tìm câu hỏi</span>
          <input value={query} onChange={(event) => setQuery(event.target.value)} placeholder="Tìm theo nội dung hoặc kỹ năng" />
        </label>
        <label><span className={studio.srOnly}>Hướng nghề</span>
          <select className={s.select} value={track} onChange={(event) => setTrack(event.target.value)}>
            <option value="">Mọi hướng nghề</option>
            {TRACKS.map((key) => <option key={key} value={key}>{TRACK_LABELS[key]}</option>)}
          </select>
        </label>
        <label><span className={studio.srOnly}>Trạng thái</span>
          <select className={s.select} value={state} onChange={(event) => setState(event.target.value)}>
            <option value="">Mọi trạng thái</option>
            {(Object.keys(STATUS_LABELS) as AssessmentStatus[]).map((key) => <option key={key} value={key}>{STATUS_LABELS[key]}</option>)}
          </select>
        </label>
      </div>

      {status === 'loading' || !checked ? (
        <p className={studio.loading} role="status">Đang tải câu hỏi…</p>
      ) : status === 'error' ? (
        <div className={studio.state} role="alert"><h2>Không tải được câu hỏi</h2><p>Kiểm tra kết nối rồi thử lại.</p>
          <div className={studio.stateActions}><button type="button" className={studio.btn} onClick={() => void load()}>Thử lại</button></div></div>
      ) : questions.length === 0 ? (
        <div className={studio.state}><h2>Chưa có câu hỏi nào</h2><p>Soạn câu đầu tiên cho bài kiểm tra đầu vào của người mới.</p>
          <div className={studio.stateActions}><Link className={studio.btn} href="/courses/manage/questions/new">Thêm câu hỏi</Link></div></div>
      ) : shown.length === 0 ? (
        <div className={studio.state}><h2>Không có câu hỏi phù hợp</h2><p>Thử đổi bộ lọc hoặc từ khóa.</p></div>
      ) : (
        <ul className={s.list} aria-label="Danh sách câu hỏi">
          {shown.map((question) => {
            const busy = busyIds.has(question.id);
            return (
              <li key={question.id} className={s.card}>
                <div>
                  <div className={s.meta}>
                    <span className={`${studio.st} ${STATUS_CLASS[question.status]}`}>{STATUS_LABELS[question.status]}</span>
                    <span className={studio.pill}>{TRACK_LABELS[question.track]}</span>
                    <span className={`${studio.pill} ${s[`lv_${question.level}`]}`}>{LEVEL_LABELS[question.level]}</span>
                    <span className={studio.pill}>{question.skill}</span>
                  </div>
                  <p className={s.prompt}>{question.prompt}</p>
                  <p className={s.sub}>
                    {question.options.length} đáp án · Cập nhật {shortDate(question.updated_at)}
                    {question.author && user?.roles?.includes('admin') ? ` · ${question.author.name}` : ''}
                  </p>
                </div>
                <div className={s.acts}>
                  <Link className={`${studio.btn} ${studio.ghost} ${studio.sm}`} href={`/courses/manage/questions/${question.id}`}>Sửa</Link>
                  {question.status !== 'published' && (
                    <button type="button" className={`${studio.btn} ${studio.sm}`} disabled={busy} onClick={() => void change(question, 'publish')}>
                      {busy ? 'Đang lưu…' : 'Xuất bản'}
                    </button>
                  )}
                  {question.status === 'published' && (
                    <button type="button" className={`${studio.btn} ${studio.ghost} ${studio.sm}`} disabled={busy} onClick={() => void change(question, 'archive')}>
                      {busy ? 'Đang lưu…' : 'Lưu trữ'}
                    </button>
                  )}
                  <button type="button" className={`${studio.btn} ${studio.ghost} ${studio.sm}`} disabled={busy} onClick={() => { setDeleteError(null); setDeleting(question); }}>Xóa</button>
                </div>
              </li>
            );
          })}
        </ul>
      )}

      {deleting && (
        <ConfirmDialog title="Xóa câu hỏi?" confirmLabel="Xóa" tone="danger" busy={busyIds.has(deleting.id)} error={deleteError}
          onConfirm={() => void confirmDelete()} onCancel={() => setDeleting(null)}>
          Câu hỏi và các đáp án sẽ bị xóa vĩnh viễn. Nếu chỉ muốn ngừng dùng, hãy chọn Lưu trữ.
        </ConfirmDialog>
      )}
    </div>
  );
}
