'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import { useParams } from 'next/navigation';
import admin from '@/components/content/admin/admin.module.css';
import { useStudioUser } from '@/app/(app)/courses/manage/questions/useStudioUser';
import { courseQuizClient, type EditableQuizQuestion } from '@/lib/courseQuizClient';

const blank = (): EditableQuizQuestion => ({ prompt: '', options: ['', '', '', ''], correct_index: 0, explanation: '' });

export default function CourseQuizEditorPage() {
  const id = useParams()?.id as string;
  const { checked, canWrite } = useStudioUser();
  const [questions, setQuestions] = useState<EditableQuizQuestion[]>(Array.from({ length: 5 }, blank));
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!checked || !canWrite || !id) return;
    let active = true;
    courseQuizClient.draft(id).then(response => {
      if (active && response.data) setQuestions(response.data.questions.map(question => ({
        prompt: question.prompt, explanation: question.explanation,
        options: question.options.map(option => option.body),
        correct_index: question.options.findIndex(option => option.is_correct),
      })));
    }).catch(() => { if (active) setError('Không tải được bài trắc nghiệm hoặc bạn không có quyền sửa.'); })
      .finally(() => { if (active) setLoaded(true); });
    return () => { active = false; };
  }, [checked, canWrite, id]);

  function update(index: number, value: Partial<EditableQuizQuestion>) {
    setQuestions(previous => previous.map((question, position) => position === index ? { ...question, ...value } : question));
  }

  async function save(publish: boolean) {
    setBusy(true); setError(null); setNotice(null);
    try {
      await courseQuizClient.save(id, questions);
      if (publish) await courseQuizClient.publish(id);
      setNotice(publish ? 'Đã đăng bài trắc nghiệm cuối khóa.' : 'Đã lưu bản nháp bài trắc nghiệm.');
    } catch { setError('Không lưu được. Hãy kiểm tra đủ 5–10 câu, mỗi câu có 4 đáp án và lời giải thích.'); }
    finally { setBusy(false); }
  }

  if (!checked || !loaded) return <p role="status">Đang tải...</p>;
  if (!canWrite) return <p role="alert">Bạn không có quyền quản lý bài trắc nghiệm.</p>;
  return <div className={admin.wrap}>
    <nav><Link href={`/courses/${id}`}>← Về khóa học</Link></nav>
    <h1>Trắc nghiệm cuối khóa</h1>
    <p>Thêm 5–10 câu. Người học cần đúng hơn 70% để đánh dấu hoàn thành. Các lượt làm bài cũ vẫn được giữ khi bạn sửa câu hỏi.</p>
    {questions.map((question, index) => <section className={admin.panel} key={index} style={{ marginBottom: '1rem' }}>
      <div className={admin.panelB}>
        <h2>Câu {index + 1}</h2>
        <label className={admin.field}>Câu hỏi
          <textarea value={question.prompt} maxLength={1000} onChange={event => update(index, { prompt: event.target.value })} />
        </label>
        {question.options.map((option, optionIndex) => <div className={admin.field} key={optionIndex}>
          <label htmlFor={`quiz-${index}-${optionIndex}`}>Đáp án {optionIndex + 1}</label>
          <div style={{ display: 'flex', gap: '.7rem', alignItems: 'center' }}>
            <input type="radio" name={`correct-${index}`} aria-label={`Đáp án đúng của câu ${index + 1}: lựa chọn ${optionIndex + 1}`}
              checked={question.correct_index === optionIndex} onChange={() => update(index, { correct_index: optionIndex })} />
            <input id={`quiz-${index}-${optionIndex}`} value={option} maxLength={500} onChange={event =>
              update(index, { options: question.options.map((item, position) => position === optionIndex ? event.target.value : item) })} />
          </div>
        </div>)}
        <label className={admin.field}>Giải thích ngắn
          <textarea value={question.explanation} maxLength={1000} onChange={event => update(index, { explanation: event.target.value })} />
        </label>
        {questions.length > 5 && <button className={`${admin.btn} ${admin.ghost}`} type="button"
          onClick={() => setQuestions(previous => previous.filter((_, position) => position !== index))}>Xóa câu</button>}
      </div>
    </section>)}
    <div className={admin.btns}>
      {questions.length < 10 && <button className={`${admin.btn} ${admin.ghost}`} type="button"
        onClick={() => setQuestions(previous => [...previous, blank()])}>Thêm câu</button>}
      <button className={`${admin.btn} ${admin.ghost}`} type="button" disabled={busy} onClick={() => void save(false)}>Lưu bản nháp</button>
      <button className={admin.btn} type="button" disabled={busy} onClick={() => void save(true)}>Lưu và đăng</button>
    </div>
    {notice && <p role="status">{notice}</p>}
    {error && <p role="alert">{error}</p>}
  </div>;
}
