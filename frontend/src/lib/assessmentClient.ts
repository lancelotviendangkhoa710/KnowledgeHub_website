import { api } from './api';

/** ASM-01: câu hỏi kiểm tra đầu vào do contributor soạn trong Studio. */
export type AssessmentTrack = 'data-engineer' | 'software-engineer';
export type AssessmentLevel = 'beginner' | 'intermediate' | 'advanced';
export type AssessmentStatus = 'draft' | 'published' | 'archived';

export type AssessmentOption = { id?: string; position?: number; body: string; is_correct: boolean };

export type AssessmentQuestion = {
  id: string;
  track: AssessmentTrack;
  skill: string;
  level: AssessmentLevel;
  prompt: string;
  explanation: string | null;
  status: AssessmentStatus;
  published_at: string | null;
  created_at: string;
  updated_at: string;
  author?: { id: string; name: string } | null;
  options: AssessmentOption[];
};

export type QuestionInput = {
  track: AssessmentTrack;
  skill: string;
  level: AssessmentLevel;
  prompt: string;
  explanation: string;
  options: { body: string; is_correct: boolean }[];
};

export const TRACK_LABELS: Record<AssessmentTrack, string> = {
  'data-engineer': 'Data Engineer',
  'software-engineer': 'Software Engineer',
};

export const LEVEL_LABELS: Record<AssessmentLevel, string> = {
  beginner: 'Cơ bản',
  intermediate: 'Trung cấp',
  advanced: 'Nâng cao',
};

export const STATUS_LABELS: Record<AssessmentStatus, string> = {
  draft: 'Bản nháp',
  published: 'Đã xuất bản',
  archived: 'Đã lưu trữ',
};

type One = { status: string; message?: string; data: AssessmentQuestion };

export const questionBankClient = {
  list: (filters: { track?: string; status?: string; q?: string } = {}) => {
    const params = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => { if (value) params.set(key, value); });
    const query = params.toString();
    return api.get<{ data: AssessmentQuestion[] }>(`/v1/assessment/questions${query ? `?${query}` : ''}`);
  },
  get: (id: string) => api.get<One>(`/v1/assessment/questions/${encodeURIComponent(id)}`),
  create: (input: QuestionInput) => api.post<One>('/v1/assessment/questions', input),
  update: (id: string, input: QuestionInput) => api.put<One>(`/v1/assessment/questions/${encodeURIComponent(id)}`, input),
  publish: (id: string) => api.post<One>(`/v1/assessment/questions/${encodeURIComponent(id)}/publish`, {}),
  archive: (id: string) => api.post<One>(`/v1/assessment/questions/${encodeURIComponent(id)}/archive`, {}),
  remove: (id: string) => api.delete<void>(`/v1/assessment/questions/${encodeURIComponent(id)}`),
};

/** Lỗi validation của Laravel → thông báo đầu tiên, hoặc câu mặc định. */
export function firstError(error: unknown, fallback: string): string {
  const e = error as { errors?: Record<string, string[]>; message?: string; status?: number };
  const first = e?.errors ? Object.values(e.errors)[0]?.[0] : undefined;
  if (first) return first;
  if (e?.status === 403) return 'Bạn không có quyền thực hiện thao tác này.';
  return fallback;
}
