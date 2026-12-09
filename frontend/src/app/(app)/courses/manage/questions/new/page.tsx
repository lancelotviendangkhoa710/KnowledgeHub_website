'use client';

import Link from 'next/link';
import studio from '../../studio.module.css';
import s from '../questions.module.css';
import QuestionEditor from '../QuestionEditor';
import { useStudioUser } from '../useStudioUser';

/** ASM-01: soạn câu hỏi mới (lưu thành bản nháp). */
export default function NewQuestionPage() {
  const { checked, canWrite } = useStudioUser();
  return (
    <div className={studio.wrap}>
      <nav className={s.crumbs} aria-label="Đường dẫn">
        <Link href="/courses/manage">Studio</Link><span aria-hidden="true">/</span>
        <Link href="/courses/manage/questions">Ngân hàng câu hỏi</Link><span aria-hidden="true">/</span><span>Câu hỏi mới</span>
      </nav>
      <header className={studio.head} style={{ paddingTop: 12 }}><h1>Câu hỏi mới</h1></header>
      {!checked ? <p className={studio.loading} role="status">Đang tải…</p>
        : canWrite ? <QuestionEditor />
          : <div className={studio.state}><h2>Chưa có quyền soạn câu hỏi</h2><p>Chỉ contributor và admin mới soạn được ngân hàng câu hỏi.</p></div>}
    </div>
  );
}
