'use client';

import Link from 'next/link';
import { useState } from 'react';
import type { FormEvent } from 'react';
import admin from '@/components/content/admin/admin.module.css';
import Select from '@/components/ui/Select';
import { errorMessage } from '@/lib/accountClient';
import { agentWorkflowClient } from '@/lib/agentWorkflowClient';
import type { GeneratedCourse } from '@/lib/agentWorkflowClient';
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
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const allowed = canCreateCourses(user);

  async function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!allowed || busy || topic.trim().length < 3) return;
    setBusy(true);
    setError(null);
    try {
      const response = await agentWorkflowClient.createCourse(topic.trim(), Number(maxVideos));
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
        <p>Nhập chủ đề, trợ lý tìm một playlist YouTube công khai phù hợp, soạn mục tiêu học cho từng video rồi đăng thành khóa học.</p>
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
          <CreatedCourse course={course} onAgain={() => { setCourse(null); setTopic(''); }} />
        ) : (
          <>
            <form className={admin.panel} onSubmit={(event) => void create(event)}>
              <div className={admin.panelH}>Thông tin khóa học</div>
              <div className={admin.panelB}>
                <div className={admin.fgrid}>
                  <div className={`${admin.field} ${admin.full}`}>
                    <label htmlFor="yt-topic">Chủ đề khóa học</label>
                    <input id="yt-topic" required minLength={3} maxLength={200} value={topic} disabled={busy} autoComplete="off" placeholder="Ví dụ: Python cho người mới bắt đầu" onChange={(event) => setTopic(event.target.value)} />
                  </div>
                  <div className={admin.field}>
                    <span className={admin.lbl}>Số video tối đa</span>
                    <Select ariaLabel="Số video tối đa" value={maxVideos} onChange={setMaxVideos} options={VIDEO_COUNTS} disabled={busy} />
                  </div>
                </div>
                <p className={styles.hint}>Khóa học được xuất bản ngay sau khi hệ thống kiểm tra video và nội dung. Bạn quản lý hoặc lưu trữ được trong Studio.</p>
                <div className={admin.btns}>
                  <button className={admin.btn} type="submit" disabled={busy || topic.trim().length < 3}>{busy ? 'Đang tạo khóa học...' : 'Tạo và đăng khóa học'}</button>
                  <Link className={`${admin.btn} ${admin.ghost}`} href="/courses/manage">Về Studio</Link>
                </div>
              </div>
            </form>
            {busy && <p className={admin.info} role="status">Đang tìm playlist và soạn nội dung. Việc này có thể mất một đến hai phút, bạn giữ trang này mở.</p>}
            {error && <p className={admin.notice} role="alert">{error}</p>}
          </>
        )}
      </div>
    </div>
  );
}
