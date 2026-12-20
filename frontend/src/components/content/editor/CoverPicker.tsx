 'use client';
import { useState } from 'react';
import CourseCover from '../CourseCover';
export type CoverChoice = { template: string; image: string; existing?: string | null; sourceVersion?: string };
export const coverColors: Record<string, string> = { sys: 'linear-gradient(135deg,#0f172a,#2563eb)', prog: 'linear-gradient(135deg,#312e81,#a855f7)', data: 'linear-gradient(135deg,#064e3b,#14b8a6)', career: 'linear-gradient(135deg,#7c2d12,#fb923c)' };
export default function CoverPicker({ value, onChange }: { value: CoverChoice; onChange: (v: CoverChoice) => void }) {
 const [error, setError] = useState('');
 return <fieldset style={{ border: 0, padding: 0, margin: '16px 0' }}><legend>Ảnh bìa khóa học</legend>
 <div style={{ position: 'relative', height: 160, borderRadius: 12, overflow: 'hidden', background: coverColors[value.template] || coverColors.sys, marginBlock: 12 }}>
 {value.image ? <img src={value.image} alt="Xem trước ảnh bìa" style={{ width: '100%', height: '100%', objectFit: 'cover' }} /> : <CourseCover src={value.existing} />}
 </div>
 <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>{Object.entries(coverColors).map(([key, color], index) => <button key={key} type="button" aria-label={`Mẫu nền ${index + 1}`} aria-pressed={value.template === key && !value.image && !value.existing} onClick={() => { onChange({ template: key, image: '' }); setError(''); }} style={{ background: color, width: 64, height: 40, borderRadius: 8, border: value.template === key && !value.image && !value.existing ? '3px solid #fff' : '1px solid #64748b', outline: '1px solid #64748b' }} />)}</div>
 <label style={{ display: 'block', marginTop: 12 }}>Tải ảnh JPEG, PNG hoặc WebP (tối đa 5 MB)
 <input type="file" accept="image/jpeg,image/png,image/webp" onChange={e => {
 const file = e.target.files?.[0]; e.target.value = ''; if (!file) return;
 if (!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) { setError('Chọn ảnh JPEG, PNG hoặc WebP tối đa 5 MB.'); return; }
 const reader = new FileReader(); reader.onerror = () => setError('Không đọc được ảnh.'); reader.onload = () => { onChange({ template: value.template, image: String(reader.result) }); setError(''); }; reader.readAsDataURL(file);
 }} /></label>{error && <p role="alert">{error}</p>}
 </fieldset>;
}
