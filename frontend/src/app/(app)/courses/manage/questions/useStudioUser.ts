'use client';

import { useEffect, useState } from 'react';
import { AuthUser, canCreateCourses, getCurrentUser, restoreSession, subscribeCurrentUser } from '@/lib/auth';

/** Người dùng hiện tại cho các trang Studio: `checked` = đã khôi phục phiên xong. */
export function useStudioUser() {
  const [user, setUser] = useState<AuthUser | null>(getCurrentUser);
  const [checked, setChecked] = useState(false);
  useEffect(() => {
    const unsubscribe = subscribeCurrentUser(() => setUser(getCurrentUser()));
    void restoreSession().finally(() => { setUser(getCurrentUser()); setChecked(true); });
    return unsubscribe;
  }, []);
  return { user, checked, canWrite: canCreateCourses(user) };
}
