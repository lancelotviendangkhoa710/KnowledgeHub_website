import { api } from './api';
import type { LearningResponse } from '@/types/learning';

/** PRF-06, ACT-BE-04: số hoạt động (bước lộ trình + khóa học hoàn thành) trong một ngày giờ Việt Nam; ngày trống bị bỏ qua. */
export type ActivityDay = { date: string; count: number };

/** PRF-07, ACT-BE-05: một bước lộ trình hoặc một khóa học đã hoàn thành. */
export type ActivityEntry =
  | {
    type: 'roadmap_step';
    item_id: string;
    item_title: string;
    article_id: string | null;
    article_title: string | null;
    roadmap_id: string;
    roadmap_title: string;
    completed_at: string;
  }
  | {
    type: 'course';
    item_id: null;
    item_title: null;
    article_id: string | null;
    article_title: string | null;
    roadmap_id: null;
    roadmap_title: null;
    completed_at: string;
  };

export type ActivityPage = LearningResponse<ActivityEntry[]> & {
  meta: { current_page: number; per_page: number; total: number; last_page: number };
};

export const activityClient = {
  daily: (from: string, to: string) =>
    api.get<LearningResponse<ActivityDay[]>>(`/learning/activity?from=${from}&to=${to}`),
  recent: (page = 1, date?: string) =>
    api.get<ActivityPage>(`/learning/activity/recent?page=${page}${date ? `&date=${date}` : ''}`),
};
