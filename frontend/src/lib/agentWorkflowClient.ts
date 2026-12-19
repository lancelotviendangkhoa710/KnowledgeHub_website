import { api } from '@/lib/api';
import type { EditableQuizQuestion } from '@/lib/courseQuizClient';

type Envelope<T> = { status: 'success'; data: T; message?: string };

export type CourseCriteria = { topic: string; goal: string; level: 'beginner' | 'intermediate' | 'advanced'; language: string };
export type PlaylistVideo = { video_id: string; title: string; available: boolean; duration_seconds: number };
export type DraftVideo = Pick<PlaylistVideo, 'video_id' | 'title' | 'available'> & { position: number; excluded: boolean };
export type PlaylistPreview = {
  source_playlist_id: string; source_playlist_title: string; total_videos: number; score: number;
  signals: { topic_goal_match: number; available_sample: number; sample_size: number;
    language_match_sample: number; level_hint: boolean; recent_sample: boolean; sample_duration_seconds: number;
    coherence_sample: number; estimated_total_duration_seconds: number };
  reasons: string[]; cautions: string[];
  videos: PlaylistVideo[]; next_page_token: string | null;
};
export type AgentCourseDraft = {
  id: string; topic: string; goal: string; level: CourseCriteria['level']; language: string; notes: string;
  playlist_id: string; playlist_title: string; status: 'queued' | 'processing' | 'needs_input' | 'ready' | 'failed' | 'published';
  phase: 'scan' | 'summarize' | 'reduce' | 'finalize'; scanned_count: number; selected_count: number;
  total_duration_seconds: number;
  issue_count: number; issues: { position: number; video_id: string; title: string }[];
  excluded_video_ids: string[]; title: string | null; summary: string | null;
  questions: EditableQuizQuestion[]; article_id: string | null; error_code: string | null;
  updated_at: string;
};
export type DraftListItem = Pick<AgentCourseDraft, 'id' | 'topic' | 'playlist_title' | 'status' | 'phase' | 'scanned_count' | 'title' | 'article_id'>;
export type GeneratedCourse = { id: string; slug: string; status: 'published' };
export type AdminAgentProposal = { approval_id: string; action: string; value: string; summary: string;
  target_user_id: string; target_name: string; expires_at: string };

export const agentWorkflowClient = {
  discover: (criteria: CourseCriteria) =>
    api.post<Envelope<{ playlists: PlaylistPreview[] }>>('/ai/agents/courses/discover', criteria),
  playlistPage: (playlistId: string, pageToken: string) =>
    api.post<Envelope<{ videos: PlaylistVideo[]; next_page_token: string | null }>>('/ai/agents/courses/page',
      { playlist_id: playlistId, page_token: pageToken }),
  drafts: () => api.get<Envelope<DraftListItem[]>>('/ai/agents/courses/drafts'),
  startDraft: (criteria: CourseCriteria, playlist: PlaylistPreview, notes: string, excludedVideoIds: string[]) =>
    api.post<Envelope<AgentCourseDraft>>('/ai/agents/courses/drafts', {
      ...criteria, playlist_id: playlist.source_playlist_id, playlist_title: playlist.source_playlist_title,
      notes, excluded_video_ids: excludedVideoIds,
    }),
  draft: (id: string) => api.get<Envelope<AgentCourseDraft>>(`/ai/agents/courses/drafts/${id}`),
  draftVideos: (id: string, page: number) => api.get<Envelope<DraftVideo[]>>(`/ai/agents/courses/drafts/${id}/videos?page=${page}`),
  updateDraft: (id: string, data: Partial<Pick<AgentCourseDraft, 'title' | 'summary' | 'questions' | 'notes' | 'excluded_video_ids'>>) =>
    api.patch<Envelope<AgentCourseDraft>>(`/ai/agents/courses/drafts/${id}`, data),
  retryDraft: (id: string) => api.post<Envelope<AgentCourseDraft>>(`/ai/agents/courses/drafts/${id}/retry`, {}),
  rescanDraft: (id: string) => api.post<Envelope<AgentCourseDraft>>(`/ai/agents/courses/drafts/${id}/rescan`, {}),
  publishDraft: (id: string) => api.post<Envelope<GeneratedCourse>>(`/ai/agents/courses/drafts/${id}/publish`, {}),

  planAdminAction: (instruction: string, targetUserId: string) =>
    api.post<Envelope<AdminAgentProposal>>('/ai/agents/admin/plan', {
      instruction, target_user_id: targetUserId,
    }),
  confirmAdminAction: (approvalId: string, currentPassword?: string) =>
    api.post<Envelope<{ id: string; status: string; roles: string[] }>>('/ai/agents/admin/confirm', {
      approval_id: approvalId, accepted: true,
      ...(currentPassword ? { ['current_password']: currentPassword } : {}),
    }),
};
