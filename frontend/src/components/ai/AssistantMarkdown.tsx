import type { ReactNode } from 'react';
import katex from 'katex';
import styles from './AssistantMarkdown.module.css';

/**
 * Hiển thị markdown gọn của trợ lý: đoạn văn, tiêu đề, danh sách, khối mã, in đậm, mã nội dòng.
 * HTML công thức chỉ được tạo bởi KaTeX với trust=false.
 * shortcut: không hỗ trợ bảng, ảnh, liên kết; thêm khi trợ lý bắt đầu trả về các dạng đó.
 */
export type Citation = { number: number; filename: string; excerpt: string };

function MathExpression({ text, display = false }: { text: string; display?: boolean }) {
  return <span dangerouslySetInnerHTML={{ __html: katex.renderToString(text, {
    displayMode: display, throwOnError: false, trust: false, maxSize: 20, maxExpand: 1000,
  }) }} />;
}

function inline(text: string, citations: Citation[] = []): ReactNode[] {
  return text.split(/(`[^`]+`|\\\([\s\S]*?\\\)|\*\*[^*]+\*\*|\[\d+\])/g).map((part, index) => {
    if (part.startsWith('\\(') && part.endsWith('\\)')) return <MathExpression key={index} text={part.slice(2, -2)} />;
    const citation = citations.find((entry) => part === `[${entry.number}]`);
    if (citation) return <span className="citationAnchor" key={index}><button type="button" aria-label={`Nguồn ${citation.number}: ${citation.filename}`}>{part}</button><span className="citationBubble" role="tooltip"><strong>{citation.filename}</strong><span>{citation.excerpt}</span></span></span>;
    if (part.startsWith('**') && part.endsWith('**') && part.length > 4) return <strong key={index}>{inline(part.slice(2, -2), citations)}</strong>;
    if (part.startsWith('`') && part.endsWith('`') && part.length > 2) return <code key={index}>{part.slice(1, -1)}</code>;
    return part;
  });
}

type Block =
  | { kind: 'p'; text: string }
  | { kind: 'h'; text: string }
  | { kind: 'ul' | 'ol'; items: string[]; start?: number }
  | { kind: 'math'; text: string; citations: string }
  | { kind: 'code'; text: string };

function parse(source: string): Block[] {
  const blocks: Block[] = [];
  const lines = source.replace(/\r\n/g, '\n').split('\n');
  let paragraph: string[] = [];
  const flush = () => {
    if (paragraph.length) blocks.push({ kind: 'p', text: paragraph.join(' ') });
    paragraph = [];
  };
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i];
    const open = /^\s{0,3}(`{3,})/.exec(line);
    if (open) {
      flush();
      const code: string[] = [];
      // CommonMark: the closing fence is only backticks, at least as long as the opening one.
      const close = new RegExp('^\\s{0,3}`{' + open[1].length + ',}\\s*$');
      for (i++; i < lines.length && !close.test(lines[i]); i++) code.push(lines[i]);
      blocks.push({ kind: 'code', text: code.join('\n') });
      continue;
    }
    const mathOpen = /^\s*(\\\[|\$\$)/.exec(line);
    if (mathOpen) {
      const close = mathOpen[1] === '\\[' ? '\\]' : '$$';
      let body = line.slice(mathOpen[0].length);
      let end = i;
      while (!body.includes(close) && end + 1 < lines.length) body += '\n' + lines[++end];
      const position = body.indexOf(close);
      if (position >= 0) {
        flush();
        blocks.push({ kind: 'math', text: body.slice(0, position).trim(), citations: '' });
        i = end;
        const tail = body.slice(position + close.length).trim();
        if (tail) lines.splice(i + 1, 0, tail);
        continue;
      }
    }
    const previous = blocks[blocks.length - 1];
    if (!paragraph.length && previous?.kind === 'math' && /^\s*(?:\[\d+\]\s*)+$/.test(line)) {
      previous.citations += line.trim();
      continue;
    }
    const heading = /^\s{0,3}#{1,6}\s+(.*)$/.exec(line);
    if (heading) { flush(); blocks.push({ kind: 'h', text: heading[1] }); continue; }
    const item = /^\s*(?:([-*•])|(\d+)[.)])\s+(.*)$/.exec(line);
    if (item) {
      flush();
      const kind = item[1] ? 'ul' : 'ol';
      const last = blocks[blocks.length - 1];
      if (last && last.kind === kind) last.items.push(item[3]);
      else blocks.push({ kind, items: [item[3]], start: item[2] ? Number(item[2]) : undefined });
      continue;
    }
    if (!line.trim()) { flush(); continue; }
    paragraph.push(line.trim());
  }
  flush();
  return blocks;
}

export default function AssistantMarkdown({ content, citations = [] }: { content: string; citations?: Citation[] }) {
  return (
    <>
      {parse(content).map((block, index) => {
        if (block.kind === 'h') return <h3 key={index}>{inline(block.text, citations)}</h3>;
        if (block.kind === 'code') return <pre key={index}><code>{block.text}</code></pre>;
        if (block.kind === 'math') return <div className={styles.formula} key={index}><div className={styles.equation}><MathExpression text={block.text} display /></div><span className={styles.sources}>{inline(block.citations, citations)}</span></div>;
        if ('items' in block) {
          const items = block.items.map((text, i) => <li key={i}>{inline(text, citations)}</li>);
          return block.kind === 'ul' ? <ul key={index}>{items}</ul> : <ol key={index} start={block.start}>{items}</ol>;
        }
        return <p key={index}>{inline(block.text, citations)}</p>;
      })}
    </>
  );
}
