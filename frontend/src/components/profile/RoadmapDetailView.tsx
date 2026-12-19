'use client';

import Link from 'next/link';
import { useState } from 'react';
import { getCurrentUser } from '@/lib/auth';
import { learningProgressClient } from '@/lib/learningProgressClient';
import type { LearningRoadmap, RoadmapItem, RoadmapItemStatus } from '@/types/learning';
import RoadmapActivity from './RoadmapActivity';
import RoadmapSteps from './RoadmapSteps';
import Tabs, { useTabParam } from './Tabs';
import TopicBar from './TopicBar';
import { completedCount, fullDateTime, itemsCount, lastActivity, formatHours, LEVEL_LABELS, progressPercent, relativeTime, STATUS_LABELS } from './roadmapMeta';
import p from './profile.module.css';
import s from './roadmapDetail.module.css';

const TAB_IDS = ['overview', 'steps', 'activity'] as const;

/** Thay danh sách bước và tính lại số đếm tổng hợp (completed_count được ưu tiên khi hiển thị). */
function withItems(roadmap: LearningRoadmap, items: RoadmapItem[]): LearningRoadmap {
  return {
    ...roadmap,
    items,
    items_count: items.length,
    completed_count: items.filter((item) => item.status === 'completed').length,
  };
}
type DetailTab = (typeof TAB_IDS)[number];

/**
 * RMR-06: trang chi tiết lộ trình kiểu trang repo. Nút "Mở lộ trình" ở trang Lộ trình của tôi dẫn tới đây;
 * chủ lộ trình cập nhật tiến độ từng bước trong tab "Các bước" (`onChange` trả lộ trình đã cập nhật).
 */
export default function RoadmapDetailView({ roadmap, onChange }: { roadmap: LearningRoadmap; onChange?: (roadmap: LearningRoadmap) => void }) {
  const [tab, setTab] = useTabParam<DetailTab>(TAB_IDS, 'overview');
  const [busyId, setBusyId] = useState<string | null>(null);
  const [progressError, setProgressError] = useState<string | null>(null);
  const isOwner = Boolean(onChange) && roadmap.user_id === getCurrentUser()?.id;
  const courses = roadmap.origin === 'ai' ? roadmap.items.flatMap((item) =>
    item.article_id && item.article_title ? [{ id: item.article_id, title: item.article_title, completed: item.ai_details?.course?.completed }] : []) : [];
  async function changeProgress(item: RoadmapItem, next: RoadmapItemStatus) {
    if (busyId || next === item.status || !onChange) return;
    setBusyId(item.id);
    setProgressError(null);
    try {
      const result = await learningProgressClient.update(item.id, next);
      const status = result.data?.status ?? next;
      const completedAt = status === 'completed' ? (item.completed_at ?? new Date().toISOString()) : null;
      onChange(withItems(roadmap, roadmap.items.map((entry) => (entry.id === item.id ? { ...entry, status, completed_at: completedAt } : entry))));
    } catch {
      setProgressError('Không cập nhật được tiến độ. Vui lòng thử lại.');
    } finally {
      setBusyId(null);
    }
  }
  const doneCount = roadmap.items.filter((item) => item.status === 'completed' && item.completed_at).length;
  const updated = lastActivity(roadmap);
  const totalHours = roadmap.items.reduce((sum, item) => sum + (item.study_hours ?? 0), 0);

  return (
    <div className={s.wrap}>
      <nav className={s.crumbs} aria-label="Đường dẫn">
        <Link href="/account?tab=roadmaps">Hồ sơ</Link>
        <span aria-hidden="true">/</span>
        <Link href="/learning/my-roadmaps">Lộ trình của tôi</Link>
      </nav>
      <header className={s.head}>
        <div className={s.titleRow}>
          <h1>{roadmap.title}</h1>
          <span className={`${p.badge} ${p[`st_${roadmap.status}`]}`}>{STATUS_LABELS[roadmap.status]}</span>
          {roadmap.origin === 'ai' && <span className={`${p.badge} ${p.ai}`}>AI tạo</span>}
          {roadmap.level && <span className={`${p.badge} ${s.levelBadge}`}>{LEVEL_LABELS[roadmap.level]}</span>}
        </div>
        <p className={s.meta}>
          <span>{completedCount(roadmap)}/{itemsCount(roadmap)} bước · {progressPercent(roadmap)}%</span>
          {roadmap.duration_weeks ? <span>Dự kiến {roadmap.duration_weeks} tuần</span> : null}
          {totalHours > 0 && <span>{formatHours(totalHours)} giờ học</span>}
          {updated && <span title={fullDateTime(updated)}>Cập nhật {relativeTime(updated)}</span>}
          <span>Tạo ngày {new Date(roadmap.created_at).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'Asia/Ho_Chi_Minh' })}</span>
        </p>
        <div className={s.actions}>
          <Link className={`${p.btn} ${p.btnSm}`} href={`/learning/my-roadmaps/${encodeURIComponent(roadmap.id)}/edit`}>Chỉnh sửa</Link>
        </div>
      </header>

      {/* Đặt ngoài các tab để lỗi luôn hiện, kể cả khi đang ở tab khác. */}
      {progressError && <p role="alert" className={s.alert}>{progressError}</p>}

      <Tabs<DetailTab>
        label="Nội dung lộ trình"
        idPrefix="roadmap"
        value={tab}
        onChange={setTab}
        tabs={[
          { id: 'overview', label: 'Tổng quan' },
          { id: 'steps', label: 'Các bước', count: itemsCount(roadmap) },
          { id: 'activity', label: 'Hoạt động', count: doneCount },
        ]}
      />

      <div role="tabpanel" id="roadmap-panel-overview" aria-labelledby="roadmap-tab-overview" tabIndex={0} hidden={tab !== 'overview'} className={p.panel}>
        <article className={s.readme}>
          <h2>Mục tiêu</h2>
          <p className={s.prose}>{roadmap.goal}</p>
          {roadmap.ai_summary && (
            <>
              <h2>Tóm tắt từ trợ lý AI</h2>
              <p className={s.prose}>{roadmap.ai_summary}</p>
            </>
          )}
          {roadmap.origin === 'ai' && (
            <>
              <h2>Khóa học phù hợp trong hệ thống</h2>
              {courses.length > 0 ? (
                <ul className={s.courseList}>
                  {courses.map((course) => (
                    <li key={course.id}><Link href={`/courses/${encodeURIComponent(course.id)}`}>{course.title}</Link>{course.completed && <span className={s.courseCompleted}>Đã hoàn thành</span>}</li>
                  ))}
                </ul>
              ) : <p className={s.note}>Hiện chưa có khóa học đã xuất bản phù hợp trong lộ trình này.</p>}
            </>
          )}
          <h2>Chủ đề</h2>
          <TopicBar topics={roadmap.topics ?? []} legend />
          {(roadmap.topics ?? []).length === 0 && <p className={s.note}>Các bước chưa gắn với khóa học nào nên chưa xác định được chủ đề.</p>}
          <h2>Tiến độ</h2>
          <div className={s.progress} aria-hidden="true"><b style={{ width: `${progressPercent(roadmap)}%` }} /></div>
          <p className={s.note}>Đã xong {completedCount(roadmap)} trên {itemsCount(roadmap)} bước ({progressPercent(roadmap)}%).</p>
        </article>
      </div>
      <div role="tabpanel" id="roadmap-panel-steps" aria-labelledby="roadmap-tab-steps" tabIndex={0} hidden={tab !== 'steps'} className={p.panel}>
        <RoadmapSteps roadmap={roadmap} onProgress={isOwner ? (item, next) => void changeProgress(item, next) : undefined} busyId={busyId} />
      </div>
      <div role="tabpanel" id="roadmap-panel-activity" aria-labelledby="roadmap-tab-activity" tabIndex={0} hidden={tab !== 'activity'} className={p.panel}>
        <RoadmapActivity roadmap={roadmap} />
      </div>
    </div>
  );
}
