import Link from 'next/link';
import admin from '@/components/content/admin/admin.module.css';
import type { GeneratedCourse } from '@/lib/agentWorkflowClient';
import styles from './agentCreate.module.css';

export default function CreatedCourse({ course, onAgain }: { course: GeneratedCourse; onAgain: () => void }) {
  return (
    <section className={admin.panel} aria-labelledby="yt-done">
      <div className={`${admin.panelH} ${styles.doneHead}`}>
        <span role="status">Đã đăng khóa học</span>
        <span className={`${admin.st} ${admin.ok}`}>Đã xuất bản</span>
      </div>
      <div className={admin.panelB}>
        <h2 id="yt-done" className={styles.title}>{course.title}</h2>
        <p className={styles.source}>
          {course.lessons.length} video
          {course.source_playlist_id && <>, lấy từ playlist <a href={`https://www.youtube.com/playlist?list=${encodeURIComponent(course.source_playlist_id)}`} target="_blank" rel="noopener noreferrer">{course.source_playlist_title || course.source_playlist_id}</a> trên YouTube</>}.
        </p>
        <ol className={styles.lessons}>
          {course.lessons.map((lesson) => (
            <li key={lesson.video_id}>
              <b>{lesson.title}</b>
              <p>{lesson.learning_objective}</p>
              <a href={`https://www.youtube.com/watch?v=${encodeURIComponent(lesson.video_id)}`} target="_blank" rel="noopener noreferrer">Xem video trên YouTube</a>
            </li>
          ))}
        </ol>
        <div className={admin.btns}>
          <Link className={admin.btn} href={`/courses/${encodeURIComponent(course.slug)}`}>Mở khóa học</Link>
          <button className={`${admin.btn} ${admin.ghost}`} type="button" onClick={onAgain}>Tạo khóa học khác</button>
        </div>
      </div>
    </section>
  );
}
