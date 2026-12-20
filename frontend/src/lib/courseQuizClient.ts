import { api } from '@/lib/api';

export type QuizOption = { id: string; body: string };
export type QuizQuestion = { id: string; prompt: string; options: QuizOption[] };
export type PublishedQuiz = { id: string; version_no: number; questions: QuizQuestion[]; passed: boolean };
export type QuizReview = { question_id: string; selected_option_id: string; correct_option_id: string; is_correct: boolean; explanation: string };
export type QuizResult = { correct_count: number; question_count: number; passed: boolean; ever_passed: boolean; review: QuizReview[] };
type Envelope<T> = { status: 'success'; data: T };

export type EditableQuizQuestion = { prompt: string; options: string[]; correct_index: number; explanation: string };
export type AuthorQuiz = { id: string; version_no: number; questions: {
  id: string; prompt: string; explanation: string; options: { id: string; body: string; is_correct: boolean }[];
}[] };

export const courseQuizClient = {
  published: (articleId: string) => api.get<Envelope<PublishedQuiz | null>>(`/v1/articles/${articleId}/quiz`),
  draft: (articleId: string) => api.get<Envelope<AuthorQuiz | null>>(`/v1/articles/${articleId}/quiz/draft`),
  save: (articleId: string, questions: EditableQuizQuestion[]) =>
    api.post<Envelope<AuthorQuiz>>(`/v1/articles/${articleId}/quiz`, { questions }),
  publish: (articleId: string) => api.post<Envelope<AuthorQuiz>>(`/v1/articles/${articleId}/quiz/publish`, {}),
  submit: (articleId: string, answers: Record<string, string>) =>
    api.post<Envelope<QuizResult>>(`/learning/articles/${articleId}/quiz/attempts`, { answers }),
};
