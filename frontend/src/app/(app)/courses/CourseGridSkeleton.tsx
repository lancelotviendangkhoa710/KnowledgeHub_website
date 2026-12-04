import s from './courses.module.css';

export default function CourseGridSkeleton() {
  return (
    <div role="status">
      <span className={s.srOnly}>Đang tải khóa học...</span>
      <div className={s.grid} aria-hidden="true">
        {Array.from({ length: 6 }, (_, i) => (
          <div key={i} className={s.skCard}>
            <div className={s.skCover} />
            <div className={s.skBody}>
              <i /><i /><i /><i />
              <div className={s.skFoot}><i /><i /></div>
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}
