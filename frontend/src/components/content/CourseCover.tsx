 'use client';
import { useEffect, useState } from 'react';
import { apiUrl, sessionFetch } from '@/lib/api';
export default function CourseCover({ src }: { src?: string | null }) {
  const [url, setUrl] = useState('');
  useEffect(() => {
    setUrl('');
    if (!src) return;
    let disposed = false;
    let objectUrl = '';
    sessionFetch(apiUrl(src.replace(/^\/api(?=\/)/, ''))).then(r => { if (!r.ok) throw new Error(); return r.blob(); })
      .then(blob => { if (!disposed) { objectUrl = URL.createObjectURL(blob); setUrl(objectUrl); } })
      .catch(() => setUrl(''));
    return () => { disposed = true; if (objectUrl) URL.revokeObjectURL(objectUrl); };
  }, [src]);
  return url ? <img src={url} alt="" style={{ position: 'absolute', inset: 0, width: '100%', height: '100%', objectFit: 'cover' }} /> : null;
}
