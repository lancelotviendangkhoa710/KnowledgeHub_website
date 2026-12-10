import Link from 'next/link';
import s from './placement.module.css';

/** ASM-02, CAR-01: lối vào hướng nghiệp và kiểm tra đầu vào, đặt ở trang Khóa học. */
export default function PlacementBanner() {
  return (
    <aside className={s.banner} aria-label="Dành cho người mới">
      <div>
        <b>Chưa biết bắt đầu từ đâu?</b>
        <p>Làm bài hướng nghiệp để biết nghề hợp với mình, hoặc kiểm tra trình độ nếu đã chọn nghề.</p>
      </div>
      <div className={s.bannerBtns}>
        <Link className={s.btn} href="/career">Hướng nghiệp</Link>
        <Link className={`${s.btn} ${s.ghost}`} href="/placement">Kiểm tra trình độ</Link>
      </div>
    </aside>
  );
}
