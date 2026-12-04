import { api } from '@/lib/api';

export type ResetLink = { email: string; token: string };
export type VerifyLink = { id: string; hash: string; expires: string; signature: string };

export const resendVerification = (email: string, captcha_token?: string) =>
  api.post('/auth/email/verification-notification', { email, captcha_token });

export const verifyEmail = (link: VerifyLink & { password?: string }) =>
  api.post<{ data: { result: 'verified' | 'already_verified' } }>('/auth/email/verify', link);

export const forgotPassword = (email: string, captcha_token?: string) =>
  api.post('/auth/forgot-password', { email, captcha_token });

export const checkResetLink = (link: ResetLink) => api.post('/auth/reset-password/check', link);

export const resetPassword = (input: ResetLink & { password: string; password_confirmation: string }) =>
  api.post('/auth/reset-password', input);
