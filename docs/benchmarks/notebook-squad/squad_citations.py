import asyncio, json, os, re, sys, time
from pathlib import Path
from app.notebook_rag import answer, AnswerInput

root=Path('/bench')
retrieval=json.loads((root/'squad-results.json').read_text(encoding='utf8'))
data=json.loads((root/'squad-vectors.json').read_text(encoding='utf8'))
chunks={c['id']:c for c in data['chunks']}
limit=int(os.getenv('BENCH_LIMIT','40'))
semaphore=asyncio.Semaphore(3)
async def evaluate(row):
    async with semaphore:
        selected=[chunks[i] for i in row['hybrid']['ids']]
        payload=AnswerInput(question=row['question'], documents=[{'id':'squad','title':'SQuAD dev excerpts'}], chunks=[{'source_id':str(c['id']),'content':c['content']} for c in selected])
        try:
            result=await answer(payload, os.environ['AI_SERVICE_TOKEN'])
            ids=[int(i) for i in re.findall(r'\[source:(\d+)\]',result['answer'])]
            norm=lambda s:' '.join(s.lower().split())
            return {'id':row['id'],'question':row['question'],'gold_answer':row['answer'],'answer':result['answer'],'cited_chunk_ids':ids,'citations':[{'id':i,'content':chunks[i]['content']} for i in dict.fromkeys(ids) if i in chunks], 'gold_in_answer':norm(row['answer']) in norm(result['answer']), 'gold_in_cited_chunk':any(norm(row['answer']) in norm(chunks[i]['content']) for i in ids if i in chunks)}
        except Exception as exc:
            return {'id':row['id'],'question':row['question'],'error_type':type(exc).__name__,'status_code':getattr(exc,'status_code',None),'detail':str(getattr(exc,'detail',''))[:200]}
async def main():
    results=await asyncio.gather(*(evaluate(r) for r in retrieval['results'][:limit]))
    (root/'squad-citation-outputs.json').write_text(json.dumps(results,ensure_ascii=False,indent=2),encoding='utf8')
    print(json.dumps({'attempted':len(results),'completed':sum('answer' in x for x in results),'errors':[{'id':x['id'],'error_type':x['error_type'],'status_code':x['status_code'],'detail':x['detail']} for x in results if 'error_type' in x]},ensure_ascii=False))
asyncio.run(main())
