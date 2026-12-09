'use client';

import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { FormEvent, useId, useState } from 'react';
import {
  AssessmentLevel, AssessmentQuestion, AssessmentTrack, firstError, LEVEL_LABELS, QuestionInput,
  questionBankClient, STATUS_LABELS, TRACK_LABELS,
} from '@/lib/assessmentClient';
import studio from '../studio.module.css';
import s from './questions.module.css';

const MIN_OPTIONS = 2;
const MAX_OPTIONS = 6;
const LETTERS = 'ABCDEF';

function blank(): QuestionInput {
  return {
    track: 'data-engineer', level: 'beginner', skill: '', prompt: '', explanation: '',
    options: [{ body: '', is_correct: true }, { body: '', is_correct: false }, { body: '', is_correct: false }, { body: '', is_correct: false }],
  };
}

function fromQuestion(question: AssessmentQuestion): QuestionInput {
  return {
    track: question.track, level: question.level, skill: question.skill, prompt: question.prompt,
    explanation: question.explanation ?? '',
    options: question.options.map((option) => ({ body: option.body, is_correct: option.is_correct })),
  };
}

/** Kiểm tra phía trình duyệt cho lỗi thường gặp; server vẫn kiểm tra lại đầy đủ. */
function validate(form: QuestionInput): string | null {
  if (form.skill.trim().length < 2) return 'Nhập kỹ năng (ít nhất 2 ký tự), ví dụ "SQL".';
  if (form.prompt.trim().length < 5) return 'Nhập nội dung câu hỏi.';
  if (form.options.some((option) => option.body.trim() === '')) return 'Đáp án không được để trống.';
  if (form.options.filter((option) => option.is_correct).length !== 1) return 'Chọn đúng một đáp án đúng.';
  const bodies = form.options.map((option) => option.body.trim().toLowerCase());
  if (new Set(bodies).size !== bodies.length) return 'Các đáp án không được trùng nhau.';
  return null;
}

/** ASM-01: soạn một câu hỏi trắc nghiệm, xem trước như người làm bài sẽ thấy. */
export default function QuestionEditor({ question }: { question?: AssessmentQuestion }) {
  const router = useRouter();
  const [form, setForm] = useState<QuestionInput>(() => (question ? fromQuestion(question) : blank()));
  const [busy, setBusy] = useState<'save' | 'publish' | null>(null);
  const [error, setError] = useState<string | null>(null);
  // Set once create succeeds, so a retry after a failed publish updates that draft instead of creating another.
  const [savedId, setSavedId] = useState<string | null>(question?.id ?? null);
  const groupName = useId();

  const set = <K extends keyof QuestionInput>(key: K, value: QuestionInput[K]) => setForm((current) => ({ ...current, [key]: value }));
  const setOption = (index: number, patch: Partial<QuestionInput['options'][number]>) => setForm((current) => ({
    ...current,
    options: current.options.map((option, i) => {
      if (patch.is_correct) return { ...option, is_correct: i === index };
      return i === index ? { ...option, ...patch } : option;
    }),
  }));
  const removeOption = (index: number) => setForm((current) => {
    const options = current.options.filter((_, i) => i !== index);
    if (!options.some((option) => option.is_correct) && options[0]) options[0] = { ...options[0], is_correct: true };
    return { ...current, options };
  });

  async function submit(publish: boolean) {
    const problem = validate(form);
    if (problem) { setError(problem); return; }
    setBusy(publish ? 'publish' : 'save');
    setError(null);
    try {
      const saved = savedId ? await questionBankClient.update(savedId, form) : await questionBankClient.create(form);
      setSavedId(saved.data.id);
      if (publish && saved.data.status !== 'published') await questionBankClient.publish(saved.data.id);
      router.push('/courses/manage/questions');
    } catch (failure) {
      setError(firstError(failure, 'Không lưu được câu hỏi. Vui lòng thử lại.'));
      setBusy(null);
    }
  }

  function onSubmit(event: FormEvent) {
    event.preventDefault();
    void submit(false);
  }

  const correct = form.options.findIndex((option) => option.is_correct);

  return (
    <form className={s.editor} onSubmit={onSubmit} noValidate>
      <div className={s.panel}>
        <div className={s.grid3}>
          <label className={s.field}><span>Hướng nghề</span>
            <select className={s.fieldSelect} value={form.track} onChange={(event) => set('track', event.target.value as AssessmentTrack)}>
              {(Object.keys(TRACK_LABELS) as AssessmentTrack[]).map((key) => <option key={key} value={key}>{TRACK_LABELS[key]}</option>)}
            </select>
          </label>
          <label className={s.field}><span>Trình độ</span>
            <select className={s.fieldSelect} value={form.level} onChange={(event) => set('level', event.target.value as AssessmentLevel)}>
              {(Object.keys(LEVEL_LABELS) as AssessmentLevel[]).map((key) => <option key={key} value={key}>{LEVEL_LABELS[key]}</option>)}
            </select>
          </label>
          <label className={s.field}><span>Kỹ năng</span>
            <input className={s.input} value={form.skill} maxLength={80} onChange={(event) => set('skill', event.target.value)} placeholder="VD: SQL" />
          </label>
        </div>

        <label className={s.field}><span>Câu hỏi</span>
          <textarea className={s.textarea} value={form.prompt} maxLength={1000} onChange={(event) => set('prompt', event.target.value)} placeholder="Nội dung câu hỏi. Có thể xuống dòng để chèn đoạn mã ngắn." />
        </label>

        <fieldset className={s.field} style={{ border: 0, padding: 0, margin: 0 }}>
          <span>Đáp án <small>· chọn nút tròn ở đáp án đúng</small></span>
          <div className={s.options}>
            {form.options.map((option, index) => (
              <div key={index} className={`${s.option} ${option.is_correct ? s.optionOk : ''}`}>
                <input type="radio" name={groupName} checked={option.is_correct} onChange={() => setOption(index, { is_correct: true })} aria-label={`Đáp án ${LETTERS[index]} là đáp án đúng`} />
                <input className={s.input} value={option.body} maxLength={300} onChange={(event) => setOption(index, { body: event.target.value })} placeholder={`Đáp án ${LETTERS[index]}`} aria-label={`Nội dung đáp án ${LETTERS[index]}`} />
                <button type="button" className={s.iconBtn} onClick={() => removeOption(index)} disabled={form.options.length <= MIN_OPTIONS} aria-label={`Xóa đáp án ${LETTERS[index]}`}>
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
                </button>
              </div>
            ))}
          </div>
          {form.options.length < MAX_OPTIONS && (
            <button type="button" className={`${studio.btn} ${studio.ghost} ${studio.sm} ${s.addOption}`} onClick={() => set('options', [...form.options, { body: '', is_correct: false }])}>
              + Thêm đáp án
            </button>
          )}
          <span className={s.hint}>Từ {MIN_OPTIONS} đến {MAX_OPTIONS} đáp án, đúng một đáp án đúng.</span>
        </fieldset>

        <label className={s.field}><span>Giải thích <small>· hiện cho người làm sau khi nộp bài</small></span>
          <textarea className={s.textarea} value={form.explanation} maxLength={2000} onChange={(event) => set('explanation', event.target.value)} placeholder="Vì sao đáp án này đúng?" />
        </label>

        {error && <p className={s.error} role="alert">{error}</p>}
        <div className={s.footer}>
          <Link className={`${studio.btn} ${studio.ghost}`} href="/courses/manage/questions">Hủy</Link>
          <button type="submit" className={`${studio.btn} ${studio.ghost}`} disabled={busy !== null}>{busy === 'save' ? 'Đang lưu…' : question ? 'Lưu thay đổi' : 'Lưu nháp'}</button>
          {question?.status !== 'published' && (
            <button type="button" className={studio.btn} disabled={busy !== null} onClick={() => void submit(true)}>{busy === 'publish' ? 'Đang xuất bản…' : 'Lưu và xuất bản'}</button>
          )}
        </div>
      </div>

      <aside className={`${s.panel} ${s.preview}`} aria-label="Xem trước">
        <span className={s.previewLabel}>Người làm bài sẽ thấy{question ? ` · ${STATUS_LABELS[question.status]}` : ''}</span>
        <p className={`${s.pq} ${form.prompt.trim() ? '' : s.pqEmpty}`}>{form.prompt.trim() || 'Nội dung câu hỏi sẽ hiện ở đây.'}</p>
        <div className={s.options}>
          {form.options.map((option, index) => (
            <div key={index} className={`${s.pOpt} ${index === correct ? s.pOptOk : ''}`}>
              <i>{LETTERS[index]}</i><span>{option.body.trim() || <span className={s.pqEmpty}>Đáp án {LETTERS[index]}</span>}</span>
            </div>
          ))}
        </div>
        {form.explanation.trim() && <p className={s.pExplain}><b>Giải thích:</b> {form.explanation.trim()}</p>}
      </aside>
    </form>
  );
}
