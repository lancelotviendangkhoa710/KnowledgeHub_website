'use client';

import Link from 'next/link';
import { useParams } from 'next/navigation';
import { useEffect, useState } from 'react';
import { AssessmentQuestion, questionBankClient } from '@/lib/assessmentClient';
import studio from '../../studio.module.css';
import s from '../questions.module.css';
import QuestionEditor from '../QuestionEditor';
import { useStudioUser } from '../useStudioUser';

/** ASM-01: sửa một câu hỏi của mình (admin sửa được mọi câu). */
export default function EditQuestionPage() {
  const params = useParams<{ id: string }>();
  const { checked, canWrite } = useStudioUser();
  const [question, setQuestion] = useState<AssessmentQuestion | null>(null);
  const [state, setState] = useState<'loading' | 'ready' | 'missing' | 'error'>('loading');
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    if (!checked || !canWrite || !params?.id) return;
    let active = true;
    setState('loading');
    questionBankClient.get(params.id)
      .then((result) => { if (active) { setQuestion(result.data); setState('ready'); } })
      .catch((error: { status?: number }) => { if (active) setState(error?.status === 404 ? 'missing' : 'error'); });
    return () => { active = false; };
  }, [checked, canWrite, params?.id, attempt]);

  return (
    <div className={studio.wrap}>
      <nav className={s.crumbs} aria-label="Đường dẫn">
        <Link href="/courses/manage">Studio</Link><span aria-hidden="true">/</span>
        <Link href="/courses/manage/questions">Ngân hàng câu hỏi</Link><span aria-hidden="true">/</span><span>Sửa câu hỏi</span>
      </nav>
      <header className={studio.head} style={{ paddingTop: 12 }}><h1>Sửa câu hỏi</h1></header>
      {checked && !canWrite ? <div className={studio.state}><h2>Chưa có quyền soạn câu hỏi</h2><p>Chỉ contributor và admin mới soạn được ngân hàng câu hỏi.</p></div>
        : state === 'missing' ? <div className={studio.state}><h2>Không tìm thấy câu hỏi</h2><p>Câu hỏi đã bị xóa hoặc không thuộc về bạn.</p>
          <div className={studio.stateActions}><Link className={studio.btn} href="/courses/manage/questions">Về ngân hàng câu hỏi</Link></div></div>
          : state === 'error' ? <div className={studio.state} role="alert"><h2>Không tải được câu hỏi</h2><p>Kiểm tra kết nối rồi thử lại.</p>
            <div className={studio.stateActions}><button type="button" className={studio.btn} onClick={() => setAttempt((n) => n + 1)}>Thử lại</button></div></div>
          : question ? <QuestionEditor question={question} /> : <p className={studio.loading} role="status">Đang tải câu hỏi…</p>}
    </div>
  );
}
