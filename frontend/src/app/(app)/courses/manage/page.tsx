'use client';

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useRouter } from 'next/navigation';
import ConfirmDialog from '@/components/content/admin/ConfirmDialog';
import { Article } from '@/types/content';
import { archiveArticle, fetchManagedArticles, publishArticle, deleteArticle, restoreArticle } from '@/lib/contentClient';
import { AuthUser, getCurrentUser, setCurrentUser as setGlobalCurrentUser, subscribeCurrentUser, canCreateCourses } from '@/lib/auth';
import { getAccessToken } from '@/lib/authToken';
import { accountClient } from '@/lib/accountClient';
import StudioHeader from './StudioHeader';
import StudioToolbar from './StudioToolbar';
import StudioTable from './StudioTable';
import { StudioEmpty, StudioLoadError, StudioLoading, StudioNoAccess, StudioNoMatch } from './StudioStates';
import styles from './studio.module.css';
import { matchesQuery, StatusFilter } from './studioUtils';

const LOGIN_URL = '/login?redirect=%2Fcourses%2Fmanage';

export default function ContributorCourseManagementPage() {
  const router = useRouter();
  const [user, setUser] = useState<AuthUser | null>(getCurrentUser);
  const [authChecked, setAuthChecked] = useState(false);
  const [articles, setArticles] = useState<Article[]>([]);
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState(false);
  const isAdmin = Boolean(user?.roles?.includes('admin'));
  const [trash, setTrash] = useState(false);
  const [deleteTarget, setDeleteTarget] = useState<Article | null>(null);
  const [deleteError, setDeleteError] = useState<string | null>(null);
  const [busyId, setBusyId] = useState<string | null>(null);
  const requestId = useRef(0);
  const [status, setStatus] = useState<StatusFilter>('all');
  const [query, setQuery] = useState('');
  const [publishingId, setPublishingId] = useState<string | null>(null);
  const [archivingId, setArchivingId] = useState<string | null>(null);
  const [archiveTarget, setArchiveTarget] = useState<Article | null>(null);
  const [archiveError, setArchiveError] = useState<string | null>(null);
  const [refocusSearch, setRefocusSearch] = useState(false);
  const searchRef = useRef<HTMLInputElement | null>(null);
  const [toastNotice, setToastNotice] = useState<string | null>(null);
  const [actionError, setActionError] = useState<string | null>(null);

  const toastTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const errorTimerRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const isCancelledRef = useRef(false);

  useEffect(() => {
    isCancelledRef.current = false;
    return () => {
      isCancelledRef.current = true;
      if (toastTimerRef.current) clearTimeout(toastTimerRef.current);
      if (errorTimerRef.current) clearTimeout(errorTimerRef.current);
    };
  }, []);

  const showToast = useCallback((msg: string) => {
    if (toastTimerRef.current) clearTimeout(toastTimerRef.current);
    setToastNotice(msg);
    toastTimerRef.current = setTimeout(() => {
      if (!isCancelledRef.current) setToastNotice(null);
    }, 4000);
  }, []);

  const showError = useCallback((msg: string) => {
    if (errorTimerRef.current) clearTimeout(errorTimerRef.current);
    setActionError(msg);
    errorTimerRef.current = setTimeout(() => {
      if (!isCancelledRef.current) setActionError(null);
    }, 5000);
  }, []);

  useEffect(() => {
    let cancelled = false;
    const unsub = subscribeCurrentUser(() => {
      if (!cancelled) setUser(getCurrentUser());
    });

    const authBearer = getAccessToken();
    const currentUser = getCurrentUser();

    if (!authBearer && !currentUser) {
      router.push(LOGIN_URL);
      return () => {
        cancelled = true;
        unsub();
      };
    }

    if (!currentUser && authBearer) {
      accountClient
        .me()
        .then((res) => {
          if (cancelled) return;
          setGlobalCurrentUser(res.data.user);
          setUser(res.data.user);
          setAuthChecked(true);
        })
        .catch(() => {
          if (cancelled) return;
          router.push(LOGIN_URL);
        });
    } else {
      setUser(currentUser);
      setAuthChecked(true);
    }

    return () => {
      cancelled = true;
      unsub();
    };
  }, [router]);

  const loadData = useCallback(async () => {
    const currentRequest = ++requestId.current;
    setLoading(true);
    try {
      const data = await fetchManagedArticles(isAdmin && trash);
      if (!isCancelledRef.current && currentRequest === requestId.current) {
        setArticles(data || []);
        setLoadError(false);
      }
    } catch {
      if (!isCancelledRef.current && currentRequest === requestId.current) {
        setLoadError(true);
        setArticles([]);
      }
    } finally {
      if (!isCancelledRef.current && currentRequest === requestId.current) setLoading(false);
    }
  }, [isAdmin, trash]);

  useEffect(() => {
    if (!authChecked || !user) return;
    if (!canCreateCourses(user)) {
      setLoading(false);
      return;
    }
    void loadData();
  }, [authChecked, user, loadData]);

  const counts = useMemo(() => ({
    published: articles.filter((a) => a.status === 'published').length,
    draft: articles.filter((a) => a.status === 'draft').length,
    archived: articles.filter((a) => a.status === 'archived').length,
  }), [articles]);

  const filteredArticles = useMemo(
    () => articles.filter((article) => (status === 'all' || article.status === status) && matchesQuery(article, query)),
    [articles, status, query],
  );

  const handlePublish = async (courseId: string) => {
    setPublishingId(courseId);
    setActionError(null);
    try {
      const updated = await publishArticle(courseId);
      setArticles((prev) =>
        prev.map((a) =>
          a.id === courseId
            ? {
                ...a,
                status: 'published',
                published_at: updated.published_at || new Date().toISOString(),
                published_version: updated.published_version || a.published_version || a.latest_version,
              }
            : a,
        ),
      );
      showToast('Đã xuất bản khóa học');
    } catch {
      showError('Không xuất bản được khóa học. Vui lòng thử lại.');
    } finally {
      setPublishingId(null);
    }
  };

  const confirmArchive = async () => {
    if (!archiveTarget) return;
    const courseId = archiveTarget.id;
    setArchivingId(courseId);
    setArchiveError(null);
    try {
      await archiveArticle(courseId);
      setArticles((prev) => prev.map((a) => (a.id === courseId ? { ...a, status: 'archived' } : a)));
      setArchiveTarget(null);
      setRefocusSearch(true); // the row's Archive button is gone, so focus needs a stable target
      showToast('Đã lưu trữ khóa học');
    } catch {
      setArchiveError('Không lưu trữ được khóa học. Vui lòng thử lại.');
    } finally {
      setArchivingId(null);
    }
  };

  // After the dialog has closed and unmounted, move focus to the search box (the opener no longer exists).
  useEffect(() => {
    if (refocusSearch && !archiveTarget && !deleteTarget) {
      searchRef.current?.focus();
      setRefocusSearch(false);
    }
  }, [refocusSearch, archiveTarget, deleteTarget]);

  const confirmDelete = async () => {
    if (!deleteTarget || busyId) return;
    const id = deleteTarget.id;
    setBusyId(id);
    setDeleteError(null);
    try {
      await deleteArticle(id);
      setArticles((prev) => prev.filter((a) => a.id !== id));
      setDeleteTarget(null);
      setRefocusSearch(true);
      showToast('Đã chuyển khóa học vào thùng rác');
    } catch (error) {
      setDeleteError(error instanceof Error ? error.message : 'Không xóa được khóa học.');
    } finally { setBusyId(null); }
  };

  const handleRestore = async (id: string) => {
    if (!isAdmin || busyId) return;
    setBusyId(id);
    try {
      await restoreArticle(id);
      setArticles((prev) => prev.filter((a) => a.id !== id));
      showToast('Đã khôi phục khóa học');
    } catch (error) {
      showError(error instanceof Error ? error.message : 'Không khôi phục được khóa học.');
    } finally { setBusyId(null); }
  };

  const clearFilters = () => {
    setQuery('');
    setStatus('all');
  };

  if (!authChecked) {
    return (
      <div className={styles.wrap}>
        <StudioHeader canCreate={false} />
        <StudioLoading label="Đang kiểm tra quyền truy cập..." />
      </div>
    );
  }

  if (!canCreateCourses(user)) {
    return (
      <div className={styles.wrap}>
        <StudioHeader canCreate={false} />
        <StudioNoAccess />
      </div>
    );
  }

  return (
    <div className={styles.wrap}>
      <StudioHeader canCreate isAdmin={isAdmin} />
      {isAdmin && <div className={styles.tools}>
        <button type="button" className={styles.btn} aria-pressed={!trash} disabled={busyId !== null} onClick={() => { setTrash(false); clearFilters(); }}>Khóa học</button>
        <button type="button" className={styles.btn} aria-pressed={trash} disabled={busyId !== null} onClick={() => { setTrash(true); clearFilters(); }}>Thùng rác</button>
      </div>}

      {toastNotice && <div role="status" className={styles.notice}>{toastNotice}</div>}
      {actionError && (
        <div role="alert" className={`${styles.notice} ${styles.err}`}>
          <span>{actionError}</span>
          <button type="button" onClick={() => setActionError(null)} aria-label="Đóng thông báo lỗi">Đóng</button>
        </div>
      )}

      {loadError ? (
        <StudioLoadError retrying={loading} onRetry={() => void loadData()} />
      ) : loading ? (
        <StudioLoading />
      ) : articles.length === 0 ? (
        trash && isAdmin ? <p role="status" className={styles.state}>Thùng rác trống.</p> : <StudioEmpty />
      ) : (
        <>
          <StudioToolbar searchRef={searchRef} query={query} onQuery={setQuery} status={status} onStatus={setStatus} counts={counts} />
          {filteredArticles.length === 0 ? (
            <StudioNoMatch onClear={clearFilters} />
          ) : (
            <StudioTable
              trash={isAdmin && trash}
              busyId={busyId}
              onDelete={(article) => { setDeleteError(null); setDeleteTarget(article); }}
              onRestore={(id) => void handleRestore(id)}
              articles={filteredArticles}
              publishingId={publishingId}
              archivingId={archivingId}
              onPublish={(id) => void handlePublish(id)}
              onArchive={(article) => { setArchiveError(null); setArchiveTarget(article); }}
            />
          )}
        </>
      )}

      {deleteTarget && (
        <ConfirmDialog title="Xóa khóa học này?" confirmLabel="Xóa" tone="danger" busy={busyId === deleteTarget.id} error={deleteError} onConfirm={() => void confirmDelete()} onCancel={() => setDeleteTarget(null)}>
          Khóa học sẽ được chuyển vào thùng rác. Quản trị viên có thể khôi phục khóa học.
        </ConfirmDialog>
      )}
      {archiveTarget && (
        <ConfirmDialog
          title="Lưu trữ khóa học này?"
          confirmLabel="Lưu trữ"
          busy={archivingId === archiveTarget.id}
          error={archiveError}
          onConfirm={() => void confirmArchive()}
          onCancel={() => setArchiveTarget(null)}
        >
          Khóa học sẽ được gỡ khỏi danh sách công khai.
        </ConfirmDialog>
      )}
    </div>
  );
}
