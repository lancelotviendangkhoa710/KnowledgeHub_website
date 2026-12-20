import FloatingCompanion from '@/components/ai/FloatingCompanion';
import type { Metadata } from 'next';
import localFont from 'next/font/local';
import './globals.css';
import 'katex/dist/katex.min.css';

const display = localFont({
  src: './fonts/PlusJakartaSans.ttf',
  weight: '500 800',
  variable: '--f-display',
  display: 'swap',
});
const body = localFont({
  src: './fonts/Roboto.ttf',
  weight: '400 700',
  variable: '--f-body',
  display: 'swap',
});
const mono = localFont({
  src: './fonts/JetBrainsMono.ttf',
  weight: '400 500',
  variable: '--f-mono',
  display: 'swap',
});

export const metadata: Metadata = {
  title: 'KnowledgeHub',
  description: 'Nền tảng học tập có chọn lọc, kèm trợ lý AI.',
};

// Chạy trước khi vẽ trang để không nháy sai màu sáng/tối (khóa localStorage: kh-theme).
// Chỉ phần đọc localStorage nằm trong try: bị chặn lưu trữ vẫn đặt data-theme theo hệ điều hành.
const themeScript = `var r=document.documentElement,s=null;try{s=localStorage.getItem('kh-theme')}catch(e){}r.setAttribute('data-theme',s==='light'||s==='dark'?s:(matchMedia('(prefers-color-scheme:dark)').matches?'dark':'light'))`;

export default function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <html lang="vi" className={`${display.variable} ${body.variable} ${mono.variable}`} suppressHydrationWarning>
      <head>
        <script dangerouslySetInnerHTML={{ __html: themeScript }} />
      </head>
      <body>{children}<FloatingCompanion /></body>
    </html>
  );
}
