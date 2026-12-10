'use client';

import Link from 'next/link';
import { useEffect, useRef, useState } from 'react';
import { CareerAnswer, careerClient, CareerMeta, CareerStep } from '@/lib/careerClient';
import p from '../placement/placement.module.css';
import s from './career.module.css';

type Phase = 'major' | 'quiz' | 'result';

/** CAR-02: trang Lộ trình mẫu với ô tìm kiếm điền sẵn tên nghề. */
const roadmapHref = (career: string) => `/learning/roadmaps?q=${encodeURIComponent(career)}`;

/**
 * CAR-01: hướng nghiệp. Chọn ngành → từng câu hỏi (server chọn câu tiếp theo theo câu trả lời trước)
 * → kết quả 3 nghề kèm lý do. Không cần đăng nhập, không lưu lại.
 */
export default function CareerPage() {
  const [meta, setMeta] = useState<CareerMeta | null>(null);
  const [loadError, setLoadError] = useState(false);
  const [major, setMajor] = useState<string | null>(null);
  const [answers, setAnswers] = useState<CareerAnswer[]>([]);
  const [step, setStep] = useState<CareerStep | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const headingRef = useRef<HTMLHeadingElement>(null);

  useEffect(() => {
    careerClient.meta().then((r) => setMeta(r.data)).catch(() => setLoadError(true));
  }, []);

  // Sau mỗi lần đổi câu hoặc sang kết quả, đưa focus tới tiêu đề để trình đọc màn hình đọc nội dung mới.
  useEffect(() => {
    if (step) headingRef.current?.focus();
  }, [step]);

  const phase: Phase = !major || !step ? 'major' : step.done ? 'result' : 'quiz';

  async function go(nextMajor: string, nextAnswers: CareerAnswer[]) {
    setBusy(true);
    setError(null);
    try {
      const r = await careerClient.step(nextMajor, nextAnswers);
      setMajor(nextMajor);
      setAnswers(nextAnswers);
      setStep(r.data);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    } catch {
      setError('Không tải được câu hỏi. Vui lòng thử lại.');
    } finally {
      setBusy(false);
    }
  }

  function restart() {
    setMajor(null);
    setAnswers([]);
    setStep(null);
    setError(null);
  }

  return (
    <div className={p.wrap}>
      <nav className={p.crumbs} aria-label="Đường dẫn"><Link href="/courses">Khóa học</Link><span aria-hidden="true">/</span><span>Hướng nghiệp</span></nav>

      {phase === 'major' && (
        <>
          <header className={p.head}>
            <p className={p.kicker}>Dành cho người mới</p>
            <h1>Bạn đang học ngành gì?</h1>
            <p>
              Trả lời từng câu về sở thích, tính cách và môi trường làm việc bạn muốn. Câu tiếp theo được chọn dựa trên câu trả lời trước,
              mỗi câu đều có thể chọn &quot;Mình chưa rõ&quot;.
              {meta ? ` Kết quả gợi ý trong ${meta.career_count} nghề công nghệ và kinh tế – kinh doanh, tối đa ${meta.max_questions} câu.` : ''}
            </p>
          </header>
          {error && <p className={p.error} role="alert">{error}</p>}
          {loadError ? (
            <div className={p.state} role="alert"><h2>Không tải được trang hướng nghiệp</h2><p>Kiểm tra kết nối rồi tải lại trang.</p></div>
          ) : !meta ? (
            <p role="status">Đang tải…</p>
          ) : (
            <div className={s.majors}>
              {meta.majors.map((m) => (
                <button key={m.key} type="button" className={s.major} disabled={busy} onClick={() => void go(m.key, [])}>
                  <b>{m.label}</b><span>{m.group}</span>
                </button>
              ))}
            </div>
          )}
        </>
      )}

      {phase === 'quiz' && step && !step.done && (
        <>
          <div className={p.quizTop}>
            <span><b>{step.question.group}</b></span>
            <span>Đã trả lời {step.answered} câu · tối đa {step.max_questions}</span>
          </div>
          <div className={p.bar} role="progressbar" aria-label="Tiến độ" aria-valuemin={0} aria-valuemax={step.max_questions} aria-valuenow={step.answered}>
            <i style={{ width: `${(step.answered / step.max_questions) * 100}%` }} />
          </div>
          <section className={p.card} aria-labelledby="career-q">
            <p className={s.hint}>{step.question.hint}</p>
            <h1 id="career-q" ref={headingRef} tabIndex={-1} className={`${p.prompt} ${s.focusTarget}`}>{step.question.prompt}</h1>
            <div className={s.options}>
              {step.question.options.map((o) => (
                <button key={o.index} type="button" className={s.option} disabled={busy}
                  onClick={() => void go(major as string, [...answers, { question_id: step.question.id, option: o.index }])}>
                  {o.text}
                </button>
              ))}
              <button type="button" className={`${s.option} ${s.unsure}`} disabled={busy}
                onClick={() => void go(major as string, [...answers, { question_id: step.question.id, option: null }])}>
                Mình chưa rõ
              </button>
            </div>
            {error && <p className={`${p.error} ${s.gapTop}`} role="alert">{error}</p>}
            <div className={p.nav}>
              <button type="button" className={`${p.btn} ${p.ghost}`} disabled={busy}
                onClick={() => (answers.length === 0 ? restart() : void go(major as string, answers.slice(0, -1)))}>
                {answers.length === 0 ? 'Đổi ngành học' : 'Câu trước'}
              </button>
              {busy && <span role="status" className={s.busy}>Đang chọn câu tiếp…</span>}
            </div>
          </section>
        </>
      )}

      {phase === 'result' && step && step.done && (
        <>
          <header className={p.head}>
            <p className={p.kicker}>Kết quả · {step.answered} câu{step.unsure_count ? `, ${step.unsure_count} câu "Mình chưa rõ"` : ''}</p>
            <h1 ref={headingRef} tabIndex={-1} className={s.focusTarget}>Bạn có thể hợp với nghề {step.result.careers[0].label}</h1>
            <p>Đây là gợi ý để tham khảo, dựa trên câu trả lời của bạn. Bạn có thể làm lại bất cứ lúc nào.</p>
          </header>

          <section className={`${p.card} ${s.topCard}`} aria-labelledby="career-top">
            <div className={s.topHead}>
              <span><b id="career-top">{step.result.careers[0].label}</b> <span className={s.field}>· {step.result.careers[0].field === 'it' ? 'Công nghệ' : 'Kinh tế – kinh doanh'}</span></span>
              <span className={s.percent}>{step.result.careers[0].percent}%</span>
            </div>
            <p className={s.desc}>{step.result.careers[0].description}</p>
            {(step.result.reasons.length > 0 || step.result.major_matches) && (
              <>
                <p className={s.reasonTitle}>Vì bạn đã chọn</p>
                <ul className={s.reasons}>
                  {step.result.reasons.map((r) => <li key={r}>&quot;{r}&quot;</li>)}
                  {step.result.major_matches && <li>Ngành học của bạn gần với nghề này</li>}
                </ul>
              </>
            )}
            <div className={s.actions}>
              <Link className={p.btn} href={roadmapHref(step.result.careers[0].label)}>Xem lộ trình {step.result.careers[0].label}</Link>
              {step.result.careers[0].placement_track
                ? <Link className={`${p.btn} ${p.ghost}`} href={`/placement?track=${encodeURIComponent(step.result.careers[0].placement_track)}`}>Kiểm tra trình độ nghề này</Link>
                : <Link className={`${p.btn} ${p.ghost}`} href="/courses">Xem khóa học</Link>}
              <button type="button" className={`${p.btn} ${p.ghost}`} onClick={restart}>Làm lại từ đầu</button>
            </div>
          </section>

          <div className={s.others}>
            {step.result.careers.slice(1).map((c) => (
              <section key={c.key} className={`${p.card} ${s.other}`} aria-label={c.label}>
                <div className={s.otherHead}><b>{c.label}</b><b>{c.percent}%</b></div>
                <p>{c.description}</p>
                <Link className={s.otherLink} href={roadmapHref(c.label)}>Xem lộ trình →</Link>
              </section>
            ))}
          </div>
          <p className={s.note}>Câu &quot;Mình chưa rõ&quot; không được tính điểm. Kết quả có thể thay đổi khi bạn học thêm và làm lại.</p>
        </>
      )}
    </div>
  );
}
