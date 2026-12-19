'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useEffect, useMemo, useState } from 'react';
import {
  AssessmentTrack, firstError, LEVEL_LABELS, PlacementAttempt, placementClient, PlacementQuestion, PlacementTrack, TRACK_LABELS,
} from '@/lib/assessmentClient';
import { getAccessToken } from '@/lib/authToken';
import s from './placement.module.css';

const LETTERS = 'ABCDEF';

const FIELDS = [
  { key: 'all', label: 'Tất cả' },
  { key: 'it', label: 'Công nghệ thông tin' },
  { key: 'business', label: 'Kinh tế – Kinh doanh' },
] as const;

/** Bỏ dấu và chữ hoa để "ky thuat" vẫn tìm ra "Kỹ thuật". */
function fold(value: string): string {
  return value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd').replace(/Đ/g, 'D').toLowerCase().trim();
}

function shortDate(value: string): string {
  return new Date(value).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Asia/Ho_Chi_Minh' });
}

/**
 * ASM-02: kiểm tra đầu vào. Chọn hướng nghề → làm bài (câu dễ trước) → nộp → trang kết quả.
 * Chấm theo quy tắc ở server: đạt 60% một mức thì được xếp lên mức tiếp theo.
 */
export default function PlacementPage() {
  const router = useRouter();
  const [signedIn, setSignedIn] = useState(false);
  const [tracks, setTracks] = useState<PlacementTrack[] | null>(null);
  const [history, setHistory] = useState<PlacementAttempt[]>([]);
  const [historyError, setHistoryError] = useState(false);
  const [historyLoading, setHistoryLoading] = useState(false);
  const [staleTest, setStaleTest] = useState(false);
  const [loadError, setLoadError] = useState(false);
  const [track, setTrack] = useState<AssessmentTrack | null>(null);
  const [questions, setQuestions] = useState<PlacementQuestion[]>([]);
  const [answers, setAnswers] = useState<Record<string, string>>({});
  const [index, setIndex] = useState(0);
  const [phase, setPhase] = useState<'choose' | 'loading' | 'quiz' | 'sending'>('choose');
  const [error, setError] = useState<string | null>(null);
  const [confirmMissing, setConfirmMissing] = useState(false);
  const [search, setSearch] = useState('');
  const [field, setField] = useState<(typeof FIELDS)[number]['key']>('all');

  function loadHistory() {
    setHistoryError(false);
    setHistoryLoading(true);
    placementClient.history()
      .then((result) => setHistory(result.data))
      .catch(() => setHistoryError(true))
      .finally(() => setHistoryLoading(false));
  }

  useEffect(() => {
    const hasSession = Boolean(getAccessToken());
    setSignedIn(hasSession);
    // CAR-01: trang hướng nghiệp mở /placement?track=... để vào thẳng bài của nghề được gợi ý.
    const wanted = new URLSearchParams(window.location.search).get('track');
    const suggested = wanted && Object.prototype.hasOwnProperty.call(TRACK_LABELS, wanted) ? (wanted as AssessmentTrack) : null;
    placementClient.tracks()
      .then((result) => {
        setTracks(result.data);
        if (suggested && hasSession && result.data.some((item) => item.key === suggested && item.ready)) void start(suggested);
        // Nghề chưa có bài: điền sẵn tên nghề vào ô tìm để người dùng thấy ngay trạng thái của nó.
        else if (suggested) setSearch(TRACK_LABELS[suggested]);
      })
      .catch(() => setLoadError(true));
    if (hasSession) loadHistory();
    // eslint-disable-next-line react-hooks/exhaustive-deps -- chỉ chạy một lần khi mở trang
  }, []);

  async function start(key: AssessmentTrack) {
    if (!getAccessToken()) {
      router.push(`/login?redirect=${encodeURIComponent(`/placement?track=${key}`)}`);
      return;
    }
    setTrack(key);
    setPhase('loading');
    setError(null);
    setStaleTest(false);
    setConfirmMissing(false);
    try {
      const result = await placementClient.questions(key);
      setQuestions(result.data);
      setAnswers({});
      setIndex(0);
      setPhase('quiz');
    } catch (failure) {
      setError(firstError(failure, 'Không tải được bài kiểm tra. Vui lòng thử lại.'));
      setPhase('choose');
    }
  }

  async function submit(force = false) {
    if (!track) return;
    const missing = questions.filter((question) => !answers[question.id]).length;
    if (missing > 0 && !force) { setConfirmMissing(true); return; }
    setConfirmMissing(false);
    setPhase('sending');
    setError(null);
    try {
      const result = await placementClient.submit(track, questions.map((question) => ({ question_id: question.id, option_id: answers[question.id] ?? null })));
      router.push(`/placement/${result.data.id}`);
    } catch (failure) {
      // 422 means the issued set no longer matches the bank: resubmitting the same answers cannot succeed.
      setStaleTest((failure as { status?: number })?.status === 422);
      setError(firstError(failure, 'Không nộp được bài. Vui lòng thử lại.'));
      setPhase('quiz');
    }
  }

  const answered = useMemo(() => questions.filter((question) => answers[question.id]).length, [questions, answers]);

  // ASM-04: tìm nghề theo tên (không dấu) và lọc theo lĩnh vực; nghề đã có bài đứng trước.
  const visible = useMemo(() => {
    const text = fold(search);
    return (tracks ?? []).filter((item) => (field === 'all' || item.field === field) && (!text || fold(item.label).includes(text)));
  }, [tracks, search, field]);
  const readyTracks = visible.filter((item) => item.ready);
  const soonTracks = visible.filter((item) => !item.ready);

  if (phase === 'quiz' || phase === 'sending') {
    const question = questions[index];
    const last = index === questions.length - 1;
    return (
      <div className={s.wrap}>
        <div className={s.quizTop}>
          <span><b>{track ? TRACK_LABELS[track] : ''}</b> · Câu {index + 1}/{questions.length}</span>
          <span>Đã trả lời {answered}/{questions.length}</span>
        </div>
        <div className={s.bar} role="progressbar" aria-label="Tiến độ làm bài" aria-valuemin={0} aria-valuemax={questions.length} aria-valuenow={answered}>
          <i style={{ width: `${(answered / Math.max(1, questions.length)) * 100}%` }} />
        </div>
        <section className={s.card} aria-labelledby="q-title">
          <div className={s.qMeta}>
            <span className={`${s.pill} ${s[`lv_${question.level}`]}`}>{LEVEL_LABELS[question.level]}</span>
            <span className={s.pill}>{question.skill}</span>
          </div>
          <p id="q-title" className={s.prompt}>{question.prompt}</p>
          <fieldset className={s.choices}>
            <legend className="kh-sr-only" style={{ position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)' }}>Chọn một đáp án</legend>
            {question.options.map((option, i) => (
              <label key={option.id} className={s.choice}>
                <input type="radio" name={`q-${question.id}`} value={option.id} checked={answers[question.id] === option.id}
                  onChange={() => setAnswers((current) => ({ ...current, [question.id]: option.id }))} />
                <i aria-hidden="true">{LETTERS[i]}</i>
                <span>{option.body}</span>
              </label>
            ))}
          </fieldset>
          {error && <p className={s.error} role="alert" style={{ marginTop: 12 }}>{error}</p>}
          {staleTest && track && (
            <div className={s.nav}>
              <button type="button" className={`${s.btn} ${s.ghost}`} onClick={() => { setStaleTest(false); setError(null); setPhase('choose'); }}>Chọn lại hướng nghề</button>
              <button type="button" className={s.btn} onClick={() => void start(track)}>Làm bài mới</button>
            </div>
          )}
          {confirmMissing && (
            <div className={s.state} role="alert" style={{ marginTop: 16, padding: 16, textAlign: 'left' }}>
              <p>Còn {questions.length - answered} câu chưa trả lời. Câu bỏ trống được tính là sai.</p>
              <div className={s.nav} style={{ marginTop: 10, justifyContent: 'flex-start' }}>
                <button type="button" className={`${s.btn} ${s.ghost}`} onClick={() => {
                  setConfirmMissing(false);
                  const next = questions.findIndex((q) => !answers[q.id]);
                  if (next >= 0) setIndex(next);
                }}>Làm tiếp câu còn thiếu</button>
                <button type="button" className={s.btn} onClick={() => void submit(true)}>Vẫn nộp bài</button>
              </div>
            </div>
          )}
          <div className={s.nav}>
            <button type="button" className={`${s.btn} ${s.ghost}`} onClick={() => setIndex((i) => Math.max(0, i - 1))} disabled={index === 0}>Câu trước</button>
            {last ? (
              <button type="button" className={s.btn} onClick={() => void submit()} disabled={phase === 'sending'}>{phase === 'sending' ? 'Đang chấm…' : 'Nộp bài'}</button>
            ) : (
              <button type="button" className={s.btn} onClick={() => setIndex((i) => Math.min(questions.length - 1, i + 1))}>Câu tiếp</button>
            )}
          </div>
          <nav className={s.dots} aria-label="Chuyển nhanh tới câu">
            {questions.map((item, i) => (
              <button key={item.id} type="button" onClick={() => setIndex(i)} aria-label={`Câu ${i + 1}${answers[item.id] ? ', đã trả lời' : ''}`}
                aria-current={i === index ? 'step' : undefined}
                className={`${s.dot} ${answers[item.id] ? s.dotDone : ''} ${i === index ? s.dotNow : ''}`}>{i + 1}</button>
            ))}
          </nav>
        </section>
      </div>
    );
  }

  return (
    <div className={s.wrap}>
      <nav className={s.crumbs} aria-label="Đường dẫn"><Link href="/courses">Khóa học</Link><span aria-hidden="true">/</span><span>Kiểm tra đầu vào</span></nav>
      <header className={s.head}>
        <p className={s.kicker}>Dành cho người mới</p>
        <h1>Kiểm tra đầu vào</h1>
        <p>Trả lời vài câu trắc nghiệm từ dễ đến khó để biết bạn nên bắt đầu ở mức nào, kỹ năng nào còn yếu và lộ trình mẫu phù hợp.</p>
        <p>Chưa biết chọn nghề nào? <Link className={s.careerLink} href="/career">Làm bài hướng nghiệp trước</Link>.</p>
      </header>
      <div className={s.steps}>
        <div className={s.step}><b>Chọn hướng nghề</b>{tracks ? `${tracks.length} nghề, gõ tên để tìm nhanh.` : 'Gõ tên nghề để tìm nhanh.'}</div>
        <div className={s.step}><b>Làm khoảng 12 câu</b>Mất chừng 10 phút, không giới hạn thời gian.</div>
        <div className={s.step}><b>Nhận kết quả</b>Trình độ, kỹ năng cần ôn và lộ trình gợi ý.</div>
      </div>

      <h2 className={s.h2}>Bạn muốn theo hướng nào?</h2>
      {error && <p className={s.error} role="alert">{error}</p>}
      {loadError ? (
        <div className={s.state} role="alert"><h2>Không tải được bài kiểm tra</h2><p>Kiểm tra kết nối rồi tải lại trang.</p></div>
      ) : !tracks ? (
        <p role="status">Đang tải…</p>
      ) : (
        <>
          <div className={s.finder}>
            <label className={s.search}>
              <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
              <span className={s.srOnly}>Tìm nghề</span>
              <input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Tìm nghề, ví dụ: Data Analyst, Kế toán…" maxLength={60} />
            </label>
            <div className={s.chips} role="group" aria-label="Lọc theo lĩnh vực">
              {FIELDS.map((item) => (
                <button key={item.key} type="button" className={s.chip} aria-pressed={field === item.key} onClick={() => setField(item.key)}>{item.label}</button>
              ))}
            </div>
          </div>

          {visible.length === 0 && (
            <div className={s.state} role="status">
              <p>Không tìm thấy nghề nào khớp với “{search.trim()}”.</p>
              <button type="button" className={`${s.btn} ${s.ghost}`} onClick={() => { setSearch(''); setField('all'); }}>Xem tất cả nghề</button>
            </div>
          )}

          {readyTracks.length > 0 && (
            <>
              <h3 className={s.h3}>Đã có bài kiểm tra <span>{readyTracks.length}</span></h3>
              <div className={s.tracks}>
                {readyTracks.map((item) => (
                  <button key={item.key} type="button" className={s.track} disabled={phase === 'loading'} onClick={() => void start(item.key)}>
                    <strong>{item.label}</strong>
                    <span>{item.question_count} câu · Cơ bản, Trung cấp, Nâng cao</span>
                    <span className={s.trackGo}>{phase === 'loading' && track === item.key ? 'Đang chuẩn bị…' : signedIn ? 'Bắt đầu →' : 'Đăng nhập để bắt đầu →'}</span>
                  </button>
                ))}
              </div>
            </>
          )}

          {soonTracks.length > 0 && (
            <>
              <h3 className={s.h3}>Đang phát triển câu hỏi <span>{soonTracks.length}</span></h3>
              <ul className={s.soon}>
                {soonTracks.map((item) => (
                  <li key={item.key}><strong>{item.label}</strong><span>Đang phát triển câu hỏi</span></li>
                ))}
              </ul>
            </>
          )}
        </>
      )}

      {historyLoading && history.length === 0 && (
        <>
          <h2 className={s.h2}>Các lần làm trước</h2>
          <p role="status">Đang tải các lần làm trước…</p>
        </>
      )}
      {!historyLoading && historyError && (
        <>
          <h2 className={s.h2}>Các lần làm trước</h2>
          <div className={s.state} role="alert">
            <p>Không tải được các lần làm trước.</p>
            <button type="button" className={`${s.btn} ${s.ghost}`} onClick={loadHistory}>Thử lại</button>
          </div>
        </>
      )}
      {!historyError && history.length > 0 && (
        <>
          <h2 className={s.h2}>Các lần làm trước</h2>
          <ul className={s.history}>
            {history.map((attempt) => (
              <li key={attempt.id}>
                <Link href={`/placement/${attempt.id}`}>
                  <span><b>{TRACK_LABELS[attempt.track]}</b> · {LEVEL_LABELS[attempt.level]} · {attempt.score}%</span>
                  <span>{shortDate(attempt.created_at)}</span>
                </Link>
              </li>
            ))}
          </ul>
        </>
      )}
    </div>
  );
}
