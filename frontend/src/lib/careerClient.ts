import type { AssessmentTrack } from './assessmentClient';
import { api } from './api';

/** CAR-01: hướng nghiệp cho người mới. Server không lưu gì: mỗi bước gửi lại toàn bộ câu trả lời. */
export type CareerMajor = { key: string; label: string; group: string };

export type CareerMeta = {
  majors: CareerMajor[];
  career_count: number;
  it_count: number;
  business_count: number;
  question_count: number;
  max_questions: number;
};

export type CareerAnswer = { question_id: string; option: number | null };

export type CareerQuestion = {
  id: string;
  group: string;
  prompt: string;
  hint: string;
  options: { index: number; text: string }[];
};

export type CareerPick = {
  key: string;
  label: string;
  field: 'it' | 'business';
  description: string;
  percent: number;
  placement_track: AssessmentTrack | null;
};

export type CareerStep =
  | { done: false; answered: number; max_questions: number; question: CareerQuestion }
  | { done: true; answered: number; unsure_count: number; result: { careers: CareerPick[]; reasons: string[]; major_matches: boolean } };

export const careerClient = {
  meta: () => api.get<{ data: CareerMeta }>('/v1/career/meta'),
  step: (major: string, answers: CareerAnswer[]) => api.post<{ data: CareerStep }>('/v1/career/step', { major, answers }),
};
