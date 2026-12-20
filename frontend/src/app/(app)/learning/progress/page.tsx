'use client';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { getAccessToken } from '@/lib/authToken';
import { probeSession, subscribeCurrentUser } from '@/lib/auth';
import { roadmapClient } from '@/lib/roadmapClient';
import { studyProgressClient, type StudyCourse, type SuggestedCourse } from '@/lib/studyProgressClient';
import type { LearningRoadmap } from '@/types/learning';
import s from './progress.module.css';
const login = '/login?redirect=%2Flearning%2Fprogress';
function date(value: string | null) { return value ? new Date(value).toLocaleDateString('vi-VN') : 'Chưa ghi nhận thời điểm'; }
export default function StudyProgressPage() {
  const router = useRouter();
  const [courses, setCourses] = useState<StudyCourse[]>([]);
  const [roadmaps, setRoadmaps] = useState<LearningRoadmap[]>([]);
  const [suggestions, setSuggestions] = useState<SuggestedCourse[]>([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [tab, setTab] = useState<'in_progress' | 'completed'>('in_progress');
  const [reload, setReload] = useState(0);
  useEffect(() => {
    let active = true;
    let session = getAccessToken();
    let unsubscribe = () => {};
    const clear = () => { setCourses([]); setRoadmaps([]); setSuggestions([]); };
    setLoading(true); setError('');
    async function load() {
      if (!session) {
        const user = await probeSession();
        if (!active) return;
        if (!user) { clear(); router.replace(login); return; }
        session = getAccessToken();
      }
      unsubscribe = subscribeCurrentUser(() => {
        if (getAccessToken() !== session) { active = false; clear(); router.replace(login); }
      });
      try {
        const [progress, maps] = await Promise.all([studyProgressClient.list(), roadmapClient.list(true)]);
        if (!active || getAccessToken() !== session) return;
        setCourses(progress.data.courses); setSuggestions(progress.data.recommendations); setRoadmaps(maps.data);
      } catch (caught) {
        if (!active) return;
        clear();
        if ((caught as { status?: number }).status === 401) router.replace(login);
        else setError('Không tải được tiến độ học tập. Hãy thử lại.');
      } finally { if (active) setLoading(false); }
    }
    void load();
    return () => { active = false; unsubscribe(); };
  }, [router, reload]);
  const shown = courses.filter(course => course.status === tab);
  const maps = roadmaps.filter(map => tab === 'completed' ? map.status === 'completed' : map.status === 'active' || map.status === 'paused');
  return <main className={s.wrap}>
    <header className={s.header}><span className={s.eyebrow}>GÓC HỌC TẬP CỦA BẠN</span><h1>Tiến độ học tập</h1><p>Tiếp nối những điều đang học, nhìn lại những gì đã hoàn thành.</p></header>
    <nav className={s.tabs} aria-label="Trạng thái học tập">{(['in_progress', 'completed'] as const).map(value => <button key={value} type="button" aria-pressed={tab === value} onClick={() => setTab(value)}>{value === 'in_progress' ? 'Đang học' : 'Đã hoàn thành'} <span>{courses.filter(c => c.status === value).length}</span></button>)}</nav>
    {loading ? <p role="status">Đang tải tiến độ…</p> : error ? <div role="alert"><p>{error}</p><button onClick={() => setReload(n => n + 1)}>Thử lại</button></div> : <>
      <section className={s.section}><div className={s.sectionHead}><h2>Khóa học <small>{shown.length}</small></h2><Link href="/courses">Khám phá khóa học →</Link></div>
        {shown.length ? <div className={s.grid}>{shown.map(course => <article className={s.card} key={course.article_id}><span className={s.tag}>{course.category || 'Khóa học'}</span><h3>{course.title}</h3><p>{tab === 'completed' ? 'Hoàn thành: ' + date(course.completed_at) : 'Bắt đầu: ' + date(course.started_at)}</p>{course.url ? <Link href={course.url}>{tab === 'completed' ? 'Xem lại khóa học' : 'Tiếp tục học'} →</Link> : <span>Khóa học hiện không còn công khai.</span>}</article>)}</div> : <div className={s.empty}><h3>{tab === 'completed' ? 'Chưa có khóa học hoàn thành' : 'Bắt đầu một hành trình mới'}</h3><p>{tab === 'completed' ? 'Khóa học bạn đánh dấu hoàn thành sẽ xuất hiện tại đây.' : 'Chọn “Bắt đầu học khóa này” trong trang khóa học để lưu vào danh sách của bạn.'}</p><Link href="/courses">Khám phá khóa học →</Link></div>}
      </section>
      <section className={s.section}><div className={s.sectionHead}><h2>Lộ trình <small>{maps.length}</small></h2><Link href="/learning/my-roadmaps">Lộ trình của tôi →</Link></div>
        {maps.length ? <div className={s.grid}>{maps.map(map => { const count = map.items.filter(i => i.status === 'completed').length; const total = map.items.length; return <article className={s.card} key={map.id}><span className={s.tag}>{map.status === 'completed' ? 'Đã hoàn thành' : map.status === 'paused' ? 'Tạm dừng' : 'Đang học'}</span><h3>{map.title}</h3><p>{count}/{total} bước hoàn thành</p><progress aria-label={`Tiến độ ${map.title}`} value={count} max={total || 1} /><Link href={`/learning/my-roadmaps/${map.id}`}>{tab === 'completed' ? 'Xem lại lộ trình' : 'Tiếp tục lộ trình'} →</Link></article>; })}</div> : <div className={s.empty}><p>{tab === 'completed' ? 'Chưa có lộ trình được đánh dấu hoàn thành.' : 'Bạn chưa có lộ trình đang học.'}</p><Link href="/learning/roadmaps">Khám phá lộ trình →</Link></div>}
      </section>
      {suggestions.length > 0 && <section className={s.section}><h2>Tiếp tục khám phá</h2><p>Các khóa học cùng danh mục với nội dung bạn đã chọn học.</p><div className={s.grid}>{suggestions.map(course => <article key={course.article_id} className={s.card}><span className={s.tag}>{course.category}</span><h3>{course.title}</h3>{course.url && <Link href={course.url}>Khám phá khóa học →</Link>}</article>)}</div></section>}
    </>}
  </main>;
}
