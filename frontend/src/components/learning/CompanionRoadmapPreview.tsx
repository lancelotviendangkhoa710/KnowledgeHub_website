'use client';

import Link from 'next/link';
import type { CompanionRoadmapDraft } from '@/lib/aiRoadmapClient';
import ai from '@/app/(app)/ai/companion/companion.module.css';
import styles from './companionRoadmapPreview.module.css';

type Props = {
  draft: CompanionRoadmapDraft;
  saving: boolean;
  onSave: () => void;
  onClose: () => void;
  closeLabel?: string;
};

export default function CompanionRoadmapPreview({ draft, saving, onSave, onClose, closeLabel = 'Tiếp tục trò chuyện' }: Props) {
  const courses = draft.items.flatMap((item) => item.course ? [item.course] : []);

  return (
    <section className={styles.preview} aria-label="Xem trước lộ trình AI">
      <div className={styles.heading}>
        <div>
          <h2>{draft.title}</h2>
          <p>{draft.summary}</p>
        </div>
        <button className={styles.close} type="button" onClick={onClose} disabled={saving} aria-label="Đóng bản xem trước lộ trình">×</button>
      </div>

      <div className={styles.courses}>
        <h3>Khóa học phù hợp trong hệ thống</h3>
        {courses.length > 0 ? (
          <ul className={styles.courseList}>
            {courses.map((course) => (
              <li key={course.id}>
                <Link href={`/courses/${encodeURIComponent(course.id)}`}>{course.title} ↗</Link>
                {course.completed && <span className={styles.completed}>Đã hoàn thành</span>}
              </li>
            ))}
          </ul>
        ) : <p>Chưa tìm được khóa học đã xuất bản phù hợp với mục tiêu này trong hệ thống.</p>}
      </div>

      <div className={styles.actions}>
        <button className={ai.btn} type="button" onClick={onSave} disabled={saving}>{saving ? 'Đang lưu lộ trình...' : 'Xác nhận và lưu lộ trình'}</button>
        <button className={`${ai.btn} ${ai.btnGhost}`} type="button" onClick={onClose} disabled={saving}>{closeLabel}</button>
      </div>
    </section>
  );
}
