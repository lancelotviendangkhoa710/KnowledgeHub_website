'use client';

import { useEffect, useState } from 'react';
import Link from 'next/link';
import { api } from '@/lib/api';
import { getCurrentUser, restoreSession, subscribeCurrentUser } from '@/lib/auth';
import { errorMessage } from '@/lib/accountClient';
import AdminTabs from '@/components/content/admin/AdminTabs';
import { AdminGate } from '@/components/content/admin/AdminGate';
import admin from '@/components/content/admin/admin.module.css';
import styles from './reports.module.css';

type Daily = { date: string; signups: number; visits: number | null; active_users: number; activities: number };
type Person = { id: string; name: string; total: number };
type Contributor = { id: string; name: string; published: number; courses_with_learners: number; enrollments: number; completions: number };
type Course = { id: string; title: string; author: string; enrollments: number; completions: number };
type Report = { daily: Daily[]; top_users: Person[]; contributors: Contributor[]; courses: { items: Course[]; page: number; last_page: number; total: number } };

function Chart({ title, data, field }: { title: string; data: Daily[]; field: keyof Omit<Daily, 'date'> }) {
  const max = Math.max(1, ...data.map((item) => Number(item[field] ?? 0)));
  return <section className={styles.card}><h3>{title}</h3><div className={styles.bars} role="img" aria-label={`${title}. Chi tiết số liệu được liệt kê bên dưới.`}>
    {data.map((item) => <div className={styles.barSlot} key={item.date} title={`${item.date}: ${item[field] ?? 'Chưa có dữ liệu'}`}>
      {item[field] === null ? <span className={styles.missing}>—</span> : <span className={styles.bar} style={{ height: `${Number(item[field]) / max * 100}%` }} />}
    </div>)}
  </div><div className={styles.dates}><span>{data[0]?.date}</span><span>{data[data.length - 1]?.date}</span></div>
    <details><summary>Xem số liệu từng ngày</summary><div className={styles.dailyList}>{data.map((item) => <div key={item.date}>{item.date}: {item[field] ?? 'Chưa có dữ liệu'}</div>)}</div></details>
  </section>;
}

function rank<T>(items: T[], getValue: (item: T) => number) {
  return items.map((item, index) => ({ item, rank: index && Number(getValue(item)) === Number(getValue(items[index - 1])) ? 0 : index + 1 }))
    .map((row, index, rows) => ({ ...row, rank: row.rank || rows.slice(0, index).reverse().find((r) => r.rank)?.rank || 1 }));
}

export default function ReportsPage() {
  const [user, setUser] = useState(getCurrentUser);
  const [restoring, setRestoring] = useState(true);
  const [retry, setRetry] = useState(0);
  const [days, setDays] = useState(30);
  const [page, setPage] = useState(1);
  const [filter, setFilter] = useState('all');
  const [report, setReport] = useState<Report | null>(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);
  useEffect(() => {
    let active = true;
    setUser(getCurrentUser());
    const unsubscribe = subscribeCurrentUser(() => setUser(getCurrentUser()));
    void restoreSession().finally(() => { if (active) setRestoring(false); });
    return () => { active = false; unsubscribe(); };
  }, []);
  useEffect(() => {
    if (!user?.roles.includes('admin')) return;
    let active = true;
    setLoading(true); setError(''); setReport(null);
    api.get<{ data: Report }>(`/admin/reports?days=${days}&page=${page}&filter=${filter}`).then((response) => { if (active) setReport(response.data); })
      .catch((e) => { if (active) setError(errorMessage(e, 'Không tải được báo cáo.')); }).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [user, days, page, filter, retry]);
  if (restoring) return <p role="status">Đang kiểm tra phiên đăng nhập...</p>;
  if (!user) return <AdminGate title="Cần đăng nhập" text="Đăng nhập bằng tài khoản quản trị để xem báo cáo."><Link className={admin.btn} href="/login?redirect=/admin/reports">Đăng nhập</Link></AdminGate>;
  if (!user.roles.includes('admin')) return <AdminGate alert title="Không có quyền" text="Chỉ quản trị viên được xem báo cáo." />;
  return <div className={admin.wrap}><AdminTabs /><div className={styles.heading}><div><h2>Báo cáo hoạt động</h2><p>Số liệu theo giờ Việt Nam; khoảng thời gian bao gồm hôm nay.</p></div>
    <label>Khoảng thời gian <select value={days} onChange={(e) => { setDays(Number(e.target.value)); setPage(1); }}><option value={7}>7 ngày</option><option value={30}>30 ngày</option><option value={90}>90 ngày</option></select></label></div>
    {loading && <p role="status">Đang tải báo cáo...</p>}{error && <div role="alert"><p>{error}</p><button type="button" className={admin.btn} onClick={() => setRetry((value) => value + 1)}>Thử lại</button></div>}
    {report && !loading && !error && <>
      <div className={styles.grid}>{([['Người đăng ký mới', 'signups'], ['Người truy cập đã đăng nhập', 'visits'], ['Người hoàn thành hoạt động học', 'active_users'], ['Lượt hoàn thành hoạt động học', 'activities']] as const).map(([title, field]) => <Chart key={field} title={title} data={report.daily} field={field} />)}</div>
      <p className={styles.note}>Ngày bắt đầu theo dõi truy cập và các ngày trước đó hiển thị chưa có dữ liệu. Hoạt động học gồm hoàn thành khóa học hoặc bước học.</p>
      <div className={styles.grid}>
        <section className={styles.card}><h3>Top người học</h3><p>Theo số khóa học hoàn thành trong kỳ.</p><div className={styles.scroll}><table><thead><tr><th scope="col">Hạng</th><th scope="col">Người dùng</th><th scope="col">Hoàn thành</th></tr></thead><tbody>{rank(report.top_users, (p) => p.total).map(({ item, rank: n }) => <tr key={item.id}><td>{n}</td><td>{item.name}</td><td>{item.total}</td></tr>)}</tbody></table></div>{!report.top_users.length && <p>Chưa có kết quả trong kỳ.</p>}</section>
        <section className={styles.card}><h3>Top contributor</h3><p>Theo số khóa học xuất bản trong kỳ; các cột người học tính theo lượt trong kỳ.</p><div className={styles.scroll}><table><thead><tr><th scope="col">Hạng</th><th scope="col">Contributor</th><th scope="col">Xuất bản</th><th scope="col">Khóa có đăng ký</th><th scope="col">Đăng ký</th><th scope="col">Hoàn thành</th></tr></thead><tbody>{rank(report.contributors, (p) => p.published).map(({ item, rank: n }) => <tr key={item.id}><td>{n}</td><td>{item.name}</td><td>{item.published}</td><td>{item.courses_with_learners}</td><td>{item.enrollments}</td><td>{item.completions}</td></tr>)}</tbody></table></div>{!report.contributors.length && <p>Chưa có kết quả trong kỳ.</p>}</section>
      </div>
      <section className={styles.card}><div className={styles.heading}><div><h3>Chi tiết khóa học</h3><p>Khóa học đang xuất bản, xếp theo lượt đăng ký trong kỳ. Không tính tác giả là người học.</p></div><label>Lọc <select value={filter} onChange={(e) => { setFilter(e.target.value); setPage(1); }}><option value="all">Tất cả</option><option value="never">Chưa từng có đăng ký</option><option value="period">Không có đăng ký trong kỳ</option></select></label></div>
        <div className={styles.scroll}><table><thead><tr><th scope="col">Khóa học</th><th scope="col">Contributor</th><th scope="col">Đăng ký trong kỳ</th><th scope="col">Hoàn thành trong kỳ</th></tr></thead><tbody>{report.courses.items.map((c) => <tr key={c.id}><td>{c.title}</td><td>{c.author}</td><td>{c.enrollments}</td><td>{c.completions}</td></tr>)}</tbody></table></div>{!report.courses.items.length && <p>Không có khóa học phù hợp.</p>}
        <nav className={styles.pager} aria-label="Phân trang khóa học"><button disabled={page <= 1} onClick={() => setPage(page - 1)}>Trước</button><span>Trang {report.courses.page} / {report.courses.last_page} · {report.courses.total} khóa học</span><button disabled={page >= report.courses.last_page} onClick={() => setPage(page + 1)}>Sau</button></nav>
      </section>
    </>}
  </div>;
}
