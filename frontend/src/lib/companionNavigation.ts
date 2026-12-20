export function companionLoginRedirect(search: string): string {
  const source = new URLSearchParams(search);
  const intent = new URLSearchParams();
  if (source.get('roadmap') === '1') intent.set('roadmap', '1');
  else if (source.get('mode') === 'notebook') intent.set('mode', 'notebook');
  const query = intent.toString();
  return `/login?redirect=${encodeURIComponent(`/ai/companion${query ? `?${query}` : ''}`)}`;
}
