import { api } from './api';
import { getAccessToken } from './authToken';
import type { LearningResponse } from '@/types/learning';

/** ACT-FE-01: một khóa học người dùng đã đánh dấu hoàn thành (lưu trên server). */
export type CourseCompletion = { article_id: string; completed_at: string | null };

const LEGACY_KEY = 'kh_completed_articles';
const LEGACY_IGNORED_KEY = 'kh_roadmap_sync_ignored';

export const courseCompletionClient = {
  list: (articleIds?: string[]) => {
    const query = articleIds?.length ? `?${articleIds.map((id) => `article_ids[]=${encodeURIComponent(id)}`).join('&')}` : '';
    return api.get<LearningResponse<CourseCompletion[]>>(`/learning/completions${query}`);
  },
  /** Đánh dấu hoàn thành; server cũng hoàn thành các bước gắn khóa học này trong lộ trình của chính người dùng. */
  complete: (articleId: string) =>
    api.put<LearningResponse<CourseCompletion>>(`/learning/articles/${encodeURIComponent(articleId)}/completion`, {}),
  /** Bỏ đánh dấu; các bước "Đã xong" gắn khóa học này quay về "Đang học". */
  uncomplete: (articleId: string) =>
    api.delete<void>(`/learning/articles/${encodeURIComponent(articleId)}/completion`),
};

let migration: Promise<void> | null = null;

/**
 * ACT-FE-02: chuyển một lần danh sách "đã hoàn thành" cũ (lưu trên trình duyệt) lên server rồi xóa khóa cũ.
 * Khóa học không còn xuất bản (404) được bỏ qua; lỗi khác giữ lại để lần sau thử tiếp.
 */
export function migrateLegacyCompletions(): Promise<void> {
  if (typeof window === 'undefined' || !getAccessToken()) return Promise.resolve();
  migration ??= (async () => {
    let ids: string[] = [];
    try {
      const raw: unknown = JSON.parse(localStorage.getItem(LEGACY_KEY) || '[]');
      ids = Array.isArray(raw) ? raw.filter((id): id is string => typeof id === 'string') : [];
    } catch {
      ids = [];
    }
    const left: string[] = [];
    for (const id of ids) {
      try {
        await courseCompletionClient.complete(id);
      } catch (error) {
        if ((error as { status?: number })?.status !== 404) left.push(id);
      }
    }
    try {
      if (left.length > 0) localStorage.setItem(LEGACY_KEY, JSON.stringify(left));
      else localStorage.removeItem(LEGACY_KEY);
      localStorage.removeItem(LEGACY_IGNORED_KEY);
    } catch {
      // Không ghi được bộ nhớ trình duyệt: lần sau chuyển lại, PUT là idempotent.
    }
  })().finally(() => { migration = null; });
  return migration;
}
