'use client';

import { translateServerMessage } from '@/lib/serverMessages';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Link from 'next/link';
import { aiRoadmapClient } from '@/lib/aiRoadmapClient';
import type { CompanionPreviewResult } from '@/lib/aiRoadmapClient';
import Select from '@/components/ui/Select';
import CompanionRoadmapPreview from './CompanionRoadmapPreview';
import ai from '@/app/(app)/ai/companion/companion.module.css';
import styles from './roadmapForm.module.css';

type ReadyPreview = Extract<CompanionPreviewResult, { state: 'ready' }>;
const CUSTOM_CHOICE = '__custom__';
const CAREER_GROUPS = [
  { label: 'Phát triển phần mềm', roles: ['Frontend Developer', 'Backend Developer', 'Full Stack Developer', 'Mobile Developer', 'Desktop Application Developer'] },
  { label: 'Đám mây và nền tảng', roles: ['DevOps Engineer', 'Site Reliability Engineer', 'Cloud Engineer', 'Platform Engineer', 'Infrastructure Engineer'] },
  { label: 'Dữ liệu', roles: ['Data Engineer', 'Data Analyst', 'Business Intelligence Analyst', 'Data Scientist', 'Machine Learning Engineer'] },
  { label: 'Trí tuệ nhân tạo', roles: ['AI Engineer', 'NLP Engineer', 'Computer Vision Engineer', 'MLOps Engineer', 'AI Research Engineer'] },
  { label: 'An ninh mạng', roles: ['Cybersecurity Analyst', 'Security Engineer', 'Application Security Engineer', 'Cloud Security Engineer', 'Penetration Tester'] },
  { label: 'Kiểm thử và chất lượng', roles: ['QA Engineer', 'Test Automation Engineer', 'Performance Test Engineer', 'Software Development Engineer in Test', 'Test Architect'] },
  { label: 'Sản phẩm và thiết kế', roles: ['Technical Product Manager', 'Technical Product Owner', 'UX Designer', 'UI Designer', 'UX Researcher'] },
  { label: 'Kiến trúc', roles: ['Software Architect', 'Solutions Architect', 'Enterprise Architect', 'Data Architect', 'Cloud Architect'] },
  { label: 'Vận hành CNTT', roles: ['IT Support Specialist', 'System Administrator', 'Network Engineer', 'Database Administrator', 'IT Operations Engineer'] },
  { label: 'Kỹ thuật chuyên biệt', roles: ['Game Developer', 'Embedded Systems Engineer', 'Blockchain Developer', 'AR/VR Developer', 'IoT Engineer'] },
] as const;

type Props = { onBack: () => void };

function apiStatus(caught: unknown): number | undefined {
  return typeof caught === 'object' && caught !== null && typeof (caught as { status?: unknown }).status === 'number'
    ? (caught as { status: number }).status : undefined;
}

export default function RoadmapForm({ onBack }: Props) {
  const [careerChoice, setCareerChoice] = useState('');
  const [careerGoal, setCareerGoal] = useState('');
  const [levelChoice, setLevelChoice] = useState('');
  const [currentLevel, setCurrentLevel] = useState('');
  const [jobRequirements, setJobRequirements] = useState('');
  const [weeks, setWeeks] = useState('12');
  const [hoursPerWeek, setHoursPerWeek] = useState('8');
  const [preview, setPreview] = useState<ReadyPreview | null>(null);
  const [loading, setLoading] = useState(false);
  const [saving, setSaving] = useState(false);
  const [savedId, setSavedId] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const inFlightRef = useRef(false);
  const saveInFlightRef = useRef(false);
  const mountedRef = useRef(true);
  const viewRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    viewRef.current?.parentElement?.scrollTo({ top: 0 });
  }, [preview, savedId]);

  useEffect(() => {
    mountedRef.current = true;
    return () => { mountedRef.current = false; };
  }, []);

  async function submit(event: FormEvent): Promise<void> {
    event.preventDefault();
    if (inFlightRef.current || saveInFlightRef.current) return;
    if (!careerGoal.trim() || !currentLevel.trim()) {
      setError('Hãy chọn mục tiêu nghề nghiệp và trình độ hiện tại.');
      return;
    }
    inFlightRef.current = true;
    setLoading(true);
    setError(null);
    setPreview(null);
    setSavedId(null);
    try {
      const form = new FormData();
      form.append('career_goal', careerGoal.trim());
      form.append('current_level', currentLevel.trim());
      if (jobRequirements.trim()) form.append('target_job_requirements', jobRequirements.trim());
      form.append('weeks', weeks);
      form.append('hours_per_week', hoursPerWeek);
      const response = await aiRoadmapClient.previewForm(form);
      if (mountedRef.current) setPreview(response.data);
    } catch (caught) {
      if (!mountedRef.current) return;
      const status = apiStatus(caught);
      setError(status === 401
        ? 'Phiên đăng nhập đã hết hạn. Hãy đăng nhập lại để tạo lộ trình.'
        : status === 422
          ? translateServerMessage((caught as { message?: string }).message ?? 'Hãy kiểm tra lại thông tin rồi thử lại.')
          : status === 429
            ? 'Bạn xem trước quá nhiều lần. Hãy đợi một phút rồi thử lại.'
            : 'Tạo lộ trình đang tạm thời không khả dụng. Biểu mẫu của bạn vẫn còn đây, hãy thử lại sau.');
    } finally {
      inFlightRef.current = false;
      if (mountedRef.current) setLoading(false);
    }
  }

  async function save(): Promise<void> {
    if (!preview || saveInFlightRef.current) return;
    saveInFlightRef.current = true;
    setSaving(true);
    setError(null);
    try {
      const response = await aiRoadmapClient.confirmForm(preview.preview_token);
      if (!mountedRef.current) return;
      setSavedId(response.data.id);
      setPreview(null);
    } catch (caught) {
      if (!mountedRef.current) return;
      const status = apiStatus(caught);
      if (status === 409 || status === 422) setPreview(null);
      setError(status === 401
        ? 'Phiên đăng nhập đã hết hạn. Hãy đăng nhập lại để lưu lộ trình này.'
        : status === 409 || status === 422
          ? 'Bản xem trước đã hết hạn, khóa học hoặc tiến độ học đã thay đổi. Hãy tạo bản xem trước mới.'
          : 'Chưa xác nhận được việc lưu. Bạn có thể thử lại an toàn, sẽ không tạo bản trùng.');
    } finally {
      saveInFlightRef.current = false;
      if (mountedRef.current) setSaving(false);
    }
  }

  if (savedId) {
    return <div ref={viewRef} className={styles.saved} role="status">
      <span className={styles.savedIcon} aria-hidden="true">✓</span>
      <h2>Đã lưu lộ trình</h2>
      <p>Lộ trình dành riêng cho bạn đã sẵn sàng để xem lại và theo dõi tiến độ.</p>
      {error && <p className={styles.error} role="alert">{error}</p>}
      <div className={styles.actions}><Link className={ai.btn} href={`/learning/my-roadmaps/${encodeURIComponent(savedId)}`}>Xem lộ trình AI của tôi</Link><button className={`${ai.btn} ${ai.btnGhost}`} type="button" onClick={() => { setSavedId(null); setPreview(null); setError(null); }}>Tạo lộ trình khác</button><button className={`${ai.btn} ${ai.btnGhost}`} type="button" onClick={onBack}>Quay lại trò chuyện</button></div>
    </div>;
  }

  if (preview) {
    return <div ref={viewRef} className={styles.result}>
      {error && <p className={styles.error} role="alert">{error}</p>}
      <div className={styles.resultToolbar}><span>Xem lại kế hoạch trước khi lưu</span><button className={`${ai.btn} ${ai.btnGhost}`} type="button" disabled={saving} onClick={() => { setPreview(null); setError(null); }}>Sửa thông tin</button></div>
      <CompanionRoadmapPreview draft={preview.draft} saving={saving} onSave={() => void save()} onClose={onBack} closeLabel="Quay lại trò chuyện" />
    </div>;
  }

  return <div ref={viewRef} className={styles.formShell}>
    <div className={styles.intro}><h2>Tạo lộ trình bằng AI</h2><p>Cho chúng tôi biết bạn muốn đi đến đâu và hiện đã làm được gì. Chúng tôi sẽ tìm tài nguyên học tập cho mục tiêu của bạn.</p></div>
    {error && <p className={styles.error} role="alert">{error}</p>}
    <form className={styles.form} onSubmit={(event) => void submit(event)}>
      <div className={styles.field}>Mục tiêu nghề nghiệp <span>*</span><Select className={styles.select} ariaLabel="Mục tiêu nghề nghiệp" required value={careerChoice} placeholder="Chọn một nghề CNTT" disabled={loading} onChange={(choice) => { setCareerChoice(choice); setCareerGoal(choice === CUSTOM_CHOICE ? '' : choice); }} options={[...CAREER_GROUPS.flatMap((group) => group.roles.map((role) => ({ value: role, label: role, group: group.label }))), { value: CUSTOM_CHOICE, label: 'Mục tiêu nghề nghiệp khác' }]} /></div>
      {careerChoice === CUSTOM_CHOICE && <label className={styles.field}>Mô tả mục tiêu nghề nghiệp <span>*</span><input required maxLength={500} value={careerGoal} onChange={(event) => setCareerGoal(event.target.value)} placeholder="Ví dụ: trở thành technical writer" disabled={loading} /></label>}
      <div className={styles.field}>Trình độ hiện tại <span>*</span><Select className={styles.select} ariaLabel="Trình độ hiện tại" required value={levelChoice} placeholder="Chọn trình độ của bạn" disabled={loading} onChange={(choice) => { setLevelChoice(choice); setCurrentLevel(choice === CUSTOM_CHOICE ? '' : choice); }} options={[{ value: 'Beginner', label: 'Mới bắt đầu' }, { value: 'Intermediate', label: 'Trung cấp' }, { value: 'Advanced', label: 'Nâng cao' }, { value: CUSTOM_CHOICE, label: 'Khác, tôi tự mô tả trình độ' }]} /></div>
      {levelChoice === CUSTOM_CHOICE && <label className={styles.field}>Mô tả trình độ hiện tại <span>*</span><input required maxLength={200} value={currentLevel} onChange={(event) => setCurrentLevel(event.target.value)} placeholder="Ví dụ: dùng Python thoải mái, mới học SQL" disabled={loading} /></label>}
      <label className={styles.field}>Yêu cầu của công việc mục tiêu (tùy chọn)<textarea maxLength={5000} rows={5} value={jobRequirements} onChange={(event) => setJobRequirements(event.target.value)} placeholder="Dán mô tả công việc hoặc mô tả các kỹ năng vị trí đó cần" disabled={loading} /></label>
      <div className={styles.numberRow}>
        <label className={styles.field}>Thời gian học (tuần) <span>*</span><input required type="number" min={1} max={104} value={weeks} onChange={(event) => setWeeks(event.target.value)} disabled={loading} /></label>
        <label className={styles.field}>Số giờ mỗi tuần <span>*</span><input required type="number" min={1} max={80} value={hoursPerWeek} onChange={(event) => setHoursPerWeek(event.target.value)} disabled={loading} /></label>
      </div>
      {loading && <p className={styles.loading} role="status"><span className={styles.spinner} aria-hidden="true" /> Đang phân tích mục tiêu, ghép khóa học và kiểm tra tài nguyên học tập...</p>}
      <div className={styles.actions}><button className={ai.btn} type="submit" disabled={loading}>{loading ? 'Đang tạo lộ trình...' : 'Xem trước lộ trình'}</button><button className={`${ai.btn} ${ai.btnGhost}`} type="button" onClick={onBack}>Quay lại trò chuyện</button></div>
    </form>
  </div>;
}
