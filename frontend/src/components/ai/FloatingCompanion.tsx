'use client';

import { useEffect, useRef, useState } from 'react';
import { usePathname } from 'next/navigation';
import { getCurrentUser, restoreSession, subscribeCurrentUser } from '@/lib/auth';
import { api } from '@/lib/api';
import { fetchArticle } from '@/lib/contentClient';
import AssistantMarkdown from './AssistantMarkdown';
import styles from './floatingCompanion.module.css';

type Message = { role: 'user' | 'assistant'; content: string };
type Context = { title: string; topic: string; description: string };

export default function FloatingCompanion() {
  const pathname = usePathname();
  const routeCourseId = /^\/courses\/([^/]+)$/.exec(pathname)?.[1];
  const courseId = routeCourseId && !['create', 'manage', 'agent-create'].includes(routeCourseId) ? routeCourseId : undefined;
  const [userId, setUserId] = useState<string | null>(null);
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState<Message[]>([]);
  const [draft, setDraft] = useState('');
  const [loadedContext, setContext] = useState<{ courseId: string; userId: string; data: Context } | null>(null);
  const context = loadedContext?.courseId === courseId && loadedContext?.userId === userId ? loadedContext.data : null;
  const [loadingContext, setLoadingContext] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');
  const generation = useRef(0);
  const lastCourse = useRef<string>();
  const thread = useRef<HTMLDivElement>(null);

  function clear() {
    generation.current += 1;
    setMessages([]);
    setDraft('');
    setError('');
    setBusy(false);
  }

  useEffect(() => {
    const update = () => setUserId(getCurrentUser()?.id ?? null);
    update();
    void restoreSession();
    return subscribeCurrentUser(update);
  }, []);

  useEffect(() => {
    clear();
    setOpen(false);
    lastCourse.current = undefined;
    setContext(null);
  }, [userId]);

  useEffect(() => {
    generation.current += 1;
    setBusy(false);
    setContext(null);
    setLoadingContext(false);
    if (!courseId || !userId) return;
    if (lastCourse.current !== courseId) clear();
    lastCourse.current = courseId;
    setContext(null);
    setLoadingContext(true);
    const controller = new AbortController();
    void fetchArticle(courseId, { signal: controller.signal }).then(article => {
      if (controller.signal.aborted) return;
      if (article) setContext({ courseId, userId, data: {
        title: (article.published_version?.title ?? article.latest_version?.title ?? article.slug).slice(0, 500),
        topic: (article.category?.name ?? '').slice(0, 500),
        description: '',
      } });
    }).catch(() => {
      if (!controller.signal.aborted) setError('Không tải được ngữ cảnh khóa học. Bạn có thể mô tả câu hỏi.');
    }).finally(() => { if (!controller.signal.aborted) setLoadingContext(false); });
    return () => { controller.abort(); generation.current += 1; };
  }, [courseId, userId]);

  useEffect(() => { thread.current?.scrollTo({ top: thread.current.scrollHeight }); }, [messages, busy, open]);

  async function send() {
    if (busy || loadingContext || !draft.trim()) return;
    const version = generation.current;
    const next: Message[] = [...messages, { role: 'user', content: draft.trim() }];
    setMessages(next);
    setDraft('');
    setBusy(true);
    setError('');
    try {
      const response = await api.post<{ data: { content: string } }>('/ai/companion/quick-chat', { messages: next.slice(-19), context });
      if (version === generation.current) setMessages([...next, { role: 'assistant', content: response.data.content }]);
    } catch {
      if (version === generation.current) {
        setMessages(messages);
        setDraft(next[next.length - 1].content);
        setError('Trợ lý chưa thể trả lời. Vui lòng thử lại.');
      }
    } finally { if (version === generation.current) setBusy(false); }
  }

  if (!userId) return null;
  return <aside className={styles.widget} aria-label="Trợ lý học tập AI">
    {open ? <section className={styles.panel}>
      <header className={styles.head}><strong>Trợ lý học tập AI</strong><button type="button" aria-label="Thu nhỏ trợ lý" onClick={() => setOpen(false)}>−</button><button type="button" aria-label="Đóng và xóa cuộc trò chuyện" onClick={() => { clear(); setOpen(false); }}>×</button></header>
      <small className={styles.notice}>Hội thoại tạm thời, mất khi tải lại trang. AI không xem video.</small>
      {context && <small className={styles.notice}>Khóa học: {context.title}</small>}
      <div className={styles.thread} ref={thread} aria-live="polite">
        {!messages.length && <p>Bạn muốn tìm hiểu điều gì về khóa học?</p>}
        {messages.map((message, index) => <div key={index} className={message.role === 'user' ? styles.user : styles.assistant}><strong>{message.role === 'user' ? 'Bạn' : 'AI'}</strong><AssistantMarkdown content={message.content} /></div>)}
        {busy && <p>AI đang trả lời…</p>}
        {error && <p role="alert">{error}</p>}
      </div>
      <form className={styles.composer} onSubmit={event => { event.preventDefault(); void send(); }}>
        <textarea aria-label="Câu hỏi cho AI" placeholder="Hỏi về bài học…" value={draft} maxLength={8000} onChange={event => setDraft(event.target.value)} />
        <button type="submit" disabled={busy || loadingContext || !draft.trim()}>Gửi</button>
      </form>
    </section> : <button className={styles.launcher} type="button" onClick={() => setOpen(true)} aria-label="Mở trợ lý học tập AI">✦ AI</button>}
  </aside>;
}
