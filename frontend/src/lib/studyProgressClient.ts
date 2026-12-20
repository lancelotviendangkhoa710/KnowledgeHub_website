import { api } from './api';
import type { LearningResponse } from '@/types/learning';
export type StudyCourse = { article_id: string; title: string; url: string | null; category: string | null; started_at: string | null; completed_at: string | null; status: 'completed' | 'in_progress' };
export type SuggestedCourse = Pick<StudyCourse, 'article_id' | 'title' | 'url' | 'category'>;
export const studyProgressClient = {
  list: () => api.get<LearningResponse<{ courses: StudyCourse[]; recommendations: SuggestedCourse[] }>>('/learning/study-progress'),
  start: (id: string) => api.put<LearningResponse<{ article_id: string; started_at: string }>>(`/learning/articles/${encodeURIComponent(id)}/enrollment`, {}),
};
