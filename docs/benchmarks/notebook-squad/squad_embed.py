import json,re
from pathlib import Path
from app.notebook_rag import index_document
from app.embedding import embed
r=Path('/bench'); questions=json.loads((r/'squad-questions.json').read_text())
chunks,vectors=index_document((r/'squad-corpus.pdf').read_bytes())
qv=embed(['query: '+x['question'] for x in questions])
rows=[]
for i,c in enumerate(chunks):
    rows.append({'id':i+1,'page':c.metadata['page'],'position':i,'content':c.page_content,'embedding':vectors[i]})
for q,v in zip(questions,qv):
    q['embedding']=v
    q['terms']=re.findall(r'[A-Za-z][A-Za-z0-9-]{2,}',q['question'])[:5]
    norm=lambda s: ' '.join(s.lower().split())
    q['gold_chunk_ids']=[c['id'] for c in rows if c['page']==q['page'] and norm(q['answer']) in norm(c['content'])]
    if not q['gold_chunk_ids']: raise RuntimeError('No answer-bearing chunk: '+q['id'])
(r/'squad-vectors.json').write_text(json.dumps({'chunks':rows,'questions':questions}),encoding='utf8')
print('chunks',len(rows),'questions',len(questions))
