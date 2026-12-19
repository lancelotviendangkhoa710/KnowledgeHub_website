'use client';

import Link from 'next/link';
import { useParams } from 'next/navigation';
import type { CSSProperties } from 'react';
import { useEffect, useState } from 'react';
import { findTemplate } from '@/data/roadmapTemplates';
import { AssessmentLevel, LEVEL_LABELS, PlacementAttempt, placementClient, TRACK_LABELS } from '@/lib/assessmentClient';
import s from '../placement.module.css';

const LEVELS: AssessmentLevel[] = ['beginner', 'intermediate', 'advanced'];
const LETTERS = 'ABCDEF';

const PLACED_TEXT: Record<AssessmentLevel, string> = {
  beginner: 'Bạn nên bắt đầu từ nền tảng: các câu cơ bản chưa đạt mức yêu cầu.',
  intermediate: 'Bạn đã vững phần cơ bản, có thể học tiếp ở mức trung cấp.',
  advanced: 'Bạn đã vững phần cơ bản và trung cấp, sẵn sàng cho nội dung nâng cao.',
};

/** ASM-02: kết quả một lần kiểm tra đầu vào (chỉ chủ bài làm xem được). */
export default function PlacementResultPage() {
  const params = useParams<{ id: string }>();
  const [attempt, setAttempt] = useState<PlacementAttempt | null>(null);
  const [failure, setFailure] = useState<'missing' | 'error' | null>(null);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    if (!params?.id) return;
    let active = true;
    setFailure(null);
    placementClient.get(params.id)
      .then((result) => { if (active) setAttempt(result.data); })
      .catch((error: { status?: number }) => { if (active) setFailure(error?.status === 404 || error?.status === 401 ? 'missing' : 'error'); });
    return () => { active = false; };
  }, [params?.id, reload]);

  if (failure) {
    return (
      <div className={s.wrap}>
        <div className={s.state} style={{ marginTop: 40 }} role="alert">
          {failure === 'missing'
            ? <><h2>Không tìm thấy kết quả</h2><p>Kết quả này không tồn tại hoặc không thuộc tài khoản của bạn.</p></>
            : <><h2>Không tải được kết quả</h2><p>Kiểm tra kết nối rồi thử lại.</p></>}
          <p style={{ marginTop: 12 }}>
            {failure === 'error'
              ? <button type="button" className={s.btn} onClick={() => setReload((n) => n + 1)}>Thử lại</button>
              : <Link className={s.btn} href="/placement">Về trang kiểm tra</Link>}
          </p>
        </div>
      </div>
    );
  }
  if (!attempt?.results) return <div className={s.wrap}><p role="status" style={{ paddingTop: 40 }}>Đang tải kết quả…</p></div>;

  const { results } = attempt;
  const template = findTemplate(results.recommended_template);
  const passMark = Math.round(results.pass_rate * 100);

  return (
    <div className={s.wrap}>
      <nav className={s.crumbs} aria-label="Đường dẫn">
        <Link href="/courses">Khóa học</Link><span aria-hidden="true">/</span>
        <Link href="/placement">Kiểm tra đầu vào</Link><span aria-hidden="true">/</span><span>Kết quả</span>
      </nav>

      <div className={s.result}>
        <section className={`${s.card} ${s.hero}`} aria-labelledby="placed">
          <div className={s.score} style={{ '--p': attempt.score } as CSSProperties} role="img" aria-label={`Đúng ${attempt.score}%`}>
            <b>{attempt.score}%</b>
          </div>
          <div className={s.heroText}>
            <span>{TRACK_LABELS[attempt.track]} · đúng {attempt.correct_count}/{attempt.question_count} câu</span>
            <h2 id="placed">Trình độ gợi ý: {LEVEL_LABELS[attempt.level]}</h2>
            <p>{results.all_levels_passed ? 'Bạn trả lời tốt ở cả ba mức. Lộ trình nâng cao giúp bạn đi sâu hơn.' : PLACED_TEXT[attempt.level]}</p>
          </div>
        </section>

        {template && (
          <section className={`${s.card} ${s.cta}`} aria-label="Lộ trình gợi ý">
            <div>
              <h3>Lộ trình gợi ý: {template.role} · {template.level}</h3>
              <p>{template.stages.length} khóa học. {template.summary}</p>
            </div>
            <div className={s.ctaBtns}>
              <Link className={`${s.btn} ${s.ghost}`} href={`/learning/roadmaps/${encodeURIComponent(template.id)}`}>Xem lộ trình</Link>
              <Link className={s.btn} href={`/learning/my-roadmaps/new?template=${encodeURIComponent(template.id)}`}>Tạo lộ trình từ mẫu này</Link>
            </div>
          </section>
        )}
        {!template && (
          <section className={`${s.card} ${s.cta}`} aria-label="Lộ trình gợi ý">
            <div>
              <h3>Lộ trình gợi ý</h3>
              <p>Lộ trình cho nghề này đang được soạn. Trong lúc chờ, bạn có thể xem các khóa học liên quan.</p>
            </div>
          </section>
        )}

        <section className={s.card} aria-labelledby="by-level">
          <h3 id="by-level" className={s.cardTitle}>Theo mức độ <small style={{ fontWeight: 400, color: 'var(--ink-3)' }}>· đạt từ {passMark}%</small></h3>
          <div className={s.levels}>
            {LEVELS.map((level) => {
              const row = results.per_level[level];
              const pct = row.total ? Math.round((row.correct / row.total) * 100) : 0;
              return (
                <div key={level} className={s.lvRow}>
                  <span>{LEVEL_LABELS[level]}</span>
                  <div className={s.track2} role="img" aria-label={`${LEVEL_LABELS[level]}: đúng ${row.correct}/${row.total}${row.passed ? ', đạt' : ', chưa đạt'}`}>
                    <i className={row.passed ? s.pass : ''} style={{ width: `${pct}%` }} />
                    <span className={s.mark} style={{ left: `${passMark}%` }} aria-hidden="true" />
                  </div>
                  <small>{row.correct}/{row.total}</small>
                </div>
              );
            })}
          </div>
        </section>

        <section className={s.card} aria-labelledby="by-skill">
          <h3 id="by-skill" className={s.cardTitle}>Theo kỹ năng</h3>
          <ul className={s.skills}>
            {results.per_skill.map((row) => (
              <li key={`${row.level}-${row.skill}`} className={s.skill}>
                <span>{row.skill} <small style={{ color: 'var(--ink-3)' }}>· {LEVEL_LABELS[row.level]}</small></span>
                <span className={row.correct === row.total ? s.strong : row.correct === 0 ? s.weak : ''}>{row.correct}/{row.total}</span>
              </li>
            ))}
          </ul>
        </section>

        <section className={`${s.card} ${s.review}`} aria-labelledby="review">
          <h3 id="review" className={s.cardTitle}>Xem lại bài làm</h3>
          {results.review.map((item, i) => (
            <details key={item.question_id}>
              <summary>
                <span className={item.is_correct ? s.ok : s.no} aria-label={item.is_correct ? 'Đúng' : 'Sai'}>{item.is_correct ? '✓' : '✕'}</span>
                <span style={{ whiteSpace: 'pre-wrap' }}>Câu {i + 1}. {item.prompt}</span>
              </summary>
              <div className={s.ans}>
                {item.options.map((option, j) => {
                  const right = option.id === item.correct_option_id;
                  const wrongPick = option.id === item.chosen_option_id && !right;
                  return (
                    <span key={option.id} className={right ? s.ansRight : wrongPick ? s.ansWrong : ''}>
                      {LETTERS[j]}. {option.body}{right ? ' — đáp án đúng' : wrongPick ? ' — bạn chọn' : ''}
                    </span>
                  );
                })}
                {item.chosen_option_id === null && <span className={s.ansWrong}>Bạn bỏ trống câu này</span>}
              </div>
              {item.explanation && <p className={s.explain}>{item.explanation}</p>}
            </details>
          ))}
        </section>
      </div>

      <p style={{ marginTop: 20, display: 'flex', gap: 8, flexWrap: 'wrap' }}>
        <Link className={`${s.btn} ${s.ghost}`} href="/placement">Làm lại bài kiểm tra</Link>
        <Link className={`${s.btn} ${s.ghost}`} href="/courses">Xem khóa học</Link>
      </p>
    </div>
  );
}
