import Link from 'next/link';
import s from './placement.module.css';

/** ASM-02: lối vào bài kiểm tra đầu vào, đặt ở trang Khóa học. */
export default function PlacementBanner() {
  return (
    <aside className={s.banner} aria-label="Kiểm tra đầu vào">
      <div>
        <b>Chưa biết bắt đầu từ đâu?</b>
        <p>Làm bài kiểm tra đầu vào khoảng 10 phút để biết trình độ và lộ trình phù hợp.</p>
      </div>
      <Link className={s.btn} href="/placement">Làm bài kiểm tra</Link>
    </aside>
  );
}
