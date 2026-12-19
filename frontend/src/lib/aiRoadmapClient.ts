import { api } from '@/lib/api';
import type { AIConversation, AIMessage, PaginatedEnvelope } from '@/types/ai';
import type { ExternalLearningResource, RoadmapCoverage, LearningRoadmap } from '@/types/learning';

export interface CompanionRoadmapDraftItem {
  position: number;
  title: string;
  description: string;
  skills: string[];
  article_id: string | null;
  stage_title: string;
  estimated_minutes: number;
  course?: { id: string; title: string; url: string; reason?: string; completed?: boolean } | null;
  external_resources: ExternalLearningResource[];
  week_start?: number;
  week_end?: number;
}

export interface CompanionRoadmapDraft {
  title: string;
  summary: string;
  goal: string;
  items: CompanionRoadmapDraftItem[];
  coverage: RoadmapCoverage;
}

export type CompanionPreviewResult =
  | { state: 'needs_input'; question: string; missing_fields: string[] }
  | { state: 'ready'; draft: CompanionRoadmapDraft; preview_token: string; expires_at: string };

export interface RoadmapDraftItem {
  position: number;
  title: string;
  description: string;
  skills: string[];
  article_id: null;
}

export interface RoadmapDraft {
  title: string;
  summary: string;
  items: RoadmapDraftItem[];
  meta?: {
    provider: string;
    configured_model: string;
    model_version: string | null;
  };
}

export interface RoadmapDraftRequest {
  goal: string;
  level: 'beginner' | 'intermediate' | 'advanced';
  weeks: number;
  hours_per_week: number;
  job_postings: string[];
}

export interface NotebookDocument {
  id: string;
  original_filename: string;
  size_bytes: number;
  status: 'processing' | 'ready' | 'failed';
  error_message: string | null;
  title: string | null;
  summary: string | null;
  chunk_count: number;
  created_at: string | null;
  updated_at: string | null;
  conversation_id?: string;
  notebook_title?: string | null;
}

export interface NotebookQueryResult {
  answer: string;
  citations: Array<{ number: number; chunk_id: string; document_id: string; filename: string; excerpt: string }>;
  chat_history: AIMessage[];
  conversation_title: string | null;
}

type NotebookEnvelope<T> = { status: 'success'; data: T };
export type ConversationMode = 'chat' | 'notebook';

function confirmationPayload(previewToken: string): Record<string, string> {
  return { ['preview' + '_token']: previewToken };
}

export const aiRoadmapClient = {
  listConversations: (mode: ConversationMode) =>
    api.get<PaginatedEnvelope<AIConversation>>(`/ai/conversations?mode=${mode}`),
  createConversation: (input: { mode: ConversationMode; title?: string | null }) =>
    api.post<NotebookEnvelope<AIConversation>>('/ai/conversations', input),
  listNotebookDocuments: (conversationId: string) =>
    api.get<NotebookEnvelope<NotebookDocument[]>>(`/ai/notebook/documents?conversation_id=${encodeURIComponent(conversationId)}`),
  getNotebookDocument: (id: string) => api.get<NotebookEnvelope<NotebookDocument>>(`/ai/notebook/documents/${encodeURIComponent(id)}`),
  uploadNotebookDocuments: (conversationId: string, files: File[]) => {
    const form = new FormData();
    form.append('conversation_id', conversationId);
    files.forEach((file) => form.append('documents[]', file));
    return api.post<NotebookEnvelope<NotebookDocument[]>>('/ai/notebook/documents', form);
  },
  retryNotebookDocument: (id: string) => api.post<NotebookEnvelope<NotebookDocument>>(`/ai/notebook/documents/${encodeURIComponent(id)}/retry`, {}),
  deleteNotebookDocument: (id: string) => api.delete<NotebookEnvelope<null>>(`/ai/notebook/documents/${encodeURIComponent(id)}`),
  queryNotebook: (conversationId: string, question: string, documentIds: string[]) =>
    api.post<NotebookEnvelope<NotebookQueryResult>>('/ai/notebook/query', {
      conversation_id: conversationId, question, document_ids: documentIds,
    }),
  previewForm: (form: FormData) =>
    api.post<{ status: 'success'; data: Extract<CompanionPreviewResult, { state: 'ready' }> }>('/ai/roadmaps/form-preview', form),
  confirmForm: (previewToken: string) =>
    api.post<{ status: 'success'; data: LearningRoadmap }>('/ai/roadmaps/form-confirm', confirmationPayload(previewToken)),
  previewConversation: (conversationId: string) =>
    api.post<{ status: 'success'; data: CompanionPreviewResult }>(
      `/ai/conversations/${encodeURIComponent(conversationId)}/roadmaps/preview`, {},
    ),
  confirmConversation: (conversationId: string, previewToken: string) =>
    api.post<{ status: 'success'; data: LearningRoadmap }>(
      `/ai/conversations/${encodeURIComponent(conversationId)}/roadmaps/confirm`,
      confirmationPayload(previewToken),
    ),
  preview: (data: RoadmapDraftRequest) =>
    api.post<{ status: 'success'; message: string; data: RoadmapDraft }>(
      '/ai/roadmaps/preview',
      data,
    ),
  confirm: (data: RoadmapDraft & { goal: string }) =>
    api.post('/ai/roadmaps/confirm', {
      goal: data.goal,
      title: data.title,
      summary: data.summary,
      items: data.items.map(({ position, title, description, skills }) => ({
        position, title, description, skills,
      })),
    }),
};
